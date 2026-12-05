/*
 * Nizam sync client -- the device half of the unified sync engine.
 *
 * One IndexedDB mirror ("nizam-sync") holds:
 *   meta     -- the registered PWA device, its authorization lease and the
 *               server sequence this device has scanned through;
 *   entities -- the role-scoped local copy of the school's synced records;
 *   outbox   -- durable operations, each with a client-minted UUID that the
 *               server deduplicates, so a lost response never doubles work.
 *
 * Guarantees the school depends on:
 *  - An offline write is QUEUED, never "done". It is shown as accepted only
 *    after the server's inbox answers accepted for that operation_id.
 *  - The lease authorizes queueing only. The server re-reads live permissions
 *    on every push; an expired or revoked lease stops queueing here too.
 *  - Conflicts come back with the server row and stay visible as conflicted
 *    until a member with settings.manage resolves them in the workspace.
 *  - Retries back off exponentially; one cross-tab lock keeps two tabs from
 *    pushing the same batch twice (the server would dedupe, but the UI must
 *    not flicker between two states).
 *  - Sign-out deletes the whole mirror: the next person on a shared school
 *    computer never sees the previous member's local data.
 */
(function () {
  'use strict';

  var DB_NAME = 'nizam-sync';
  var DB_VERSION = 1;
  var LOCK_NAME = 'nizam-sync:flush';
  var PULL_LIMIT = 500;
  var PUSH_BATCH = 100;
  var MAX_BACKOFF_MS = 15 * 60 * 1000;
  var ACCEPTED_KEEP_MS = 7 * 24 * 60 * 60 * 1000;
  var ACCEPTED_KEEP_MAX = 200;

  var channel = null;
  // Sign-out is final for this page: once purged, nothing may reopen the
  // database -- openDb() would silently recreate it, handing the next person
  // an empty-but-present mirror and resurrecting background activity.
  var purged = false;
  try {
    channel = 'BroadcastChannel' in window ? new BroadcastChannel('nizam-sync') : null;
  } catch (error) { channel = null; }

  function isEnglish() {
    return (document.documentElement.lang || 'ar').toLowerCase().indexOf('en') === 0;
  }
  function t(ar, en) { return isEnglish() ? en : ar; }

  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    var bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    var hex = Array.prototype.map.call(bytes, function (b) {
      return ('0' + b.toString(16)).slice(-2);
    }).join('');
    return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' +
      hex.slice(16, 20) + '-' + hex.slice(20);
  }

  // ------------------------------------------------------------ IndexedDB
  function openDb() {
    return new Promise(function (resolve, reject) {
      if (purged) { reject(new Error('purged')); return; }
      if (!('indexedDB' in window)) { reject(new Error('IndexedDB unavailable')); return; }
      var request = indexedDB.open(DB_NAME, DB_VERSION);
      request.onupgradeneeded = function () {
        var db = request.result;
        if (!db.objectStoreNames.contains('meta')) {
          db.createObjectStore('meta', { keyPath: 'key' });
        }
        if (!db.objectStoreNames.contains('entities')) {
          db.createObjectStore('entities', { keyPath: ['entity_type', 'entity_id'] });
        }
        if (!db.objectStoreNames.contains('outbox')) {
          var outbox = db.createObjectStore('outbox', { keyPath: 'operation_id' });
          outbox.createIndex('status', 'status', { unique: false });
        }
      };
      request.onsuccess = function () { resolve(request.result); };
      request.onerror = function () { reject(request.error); };
    });
  }

  function tx(stores, mode, operation) {
    return openDb().then(function (db) {
      return new Promise(function (resolve, reject) {
        var transaction = db.transaction(stores, mode);
        var request = operation(transaction);
        function done(callback, value) {
          db.close(); // lingering connections would block the sign-out purge
          callback(value);
        }
        transaction.oncomplete = function () {
          done(resolve, request && request.result !== undefined ? request.result : undefined);
        };
        transaction.onerror = function () { done(reject, transaction.error); };
        transaction.onabort = function () { done(reject, transaction.error); };
      });
    });
  }

  function metaGet(key) {
    return tx(['meta'], 'readonly', function (transaction) {
      return transaction.objectStore('meta').get(key);
    }).then(function (row) { return row ? row.value : null; });
  }

  function metaSet(key, value) {
    return tx(['meta'], 'readwrite', function (transaction) {
      return transaction.objectStore('meta').put({ key: key, value: value });
    });
  }

  function outboxAll() {
    return tx(['outbox'], 'readonly', function (transaction) {
      return transaction.objectStore('outbox').getAll();
    }).catch(function () { return []; });
  }

  function outboxPut(row) {
    return tx(['outbox'], 'readwrite', function (transaction) {
      return transaction.objectStore('outbox').put(row);
    });
  }

  function outboxDelete(operationId) {
    return tx(['outbox'], 'readwrite', function (transaction) {
      return transaction.objectStore('outbox').delete(operationId);
    });
  }

  function entitiesAll(type) {
    return tx(['entities'], 'readonly', function (transaction) {
      return transaction.objectStore('entities').getAll();
    }).then(function (rows) {
      return type ? rows.filter(function (row) { return row.entity_type === type; }) : rows;
    }).catch(function () { return []; });
  }

  function applyChanges(changes) {
    if (!changes.length) { return Promise.resolve(); }
    return tx(['entities'], 'readwrite', function (transaction) {
      var store = transaction.objectStore('entities');
      changes.forEach(function (change) {
        if (change.op === 'delete') {
          store.delete([change.entity_type, change.entity_id]);
        } else {
          store.put({
            entity_type: change.entity_type,
            entity_id: change.entity_id,
            payload: change.payload,
            seq: change.seq,
            at: change.at
          });
        }
      });
      return null;
    });
  }

  // ------------------------------------------------------------- HTTP
  function freshToken() {
    return fetch('/csrf-token', {
      credentials: 'same-origin', cache: 'no-store',
      headers: { 'Accept': 'application/json' }
    }).then(function (response) {
      if (!response.ok) { return null; }
      return response.json().then(function (body) {
        return body && typeof body.token === 'string' ? body.token : null;
      });
    }).catch(function () { return null; });
  }

  function getJson(url) {
    return fetch(url, {
      credentials: 'same-origin', cache: 'no-store',
      headers: { 'Accept': 'application/json' }
    }).then(function (response) {
      return response.json().catch(function () { return null; }).then(function (body) {
        return { status: response.status, body: body };
      });
    });
  }

  function postForm(url, fields) {
    return freshToken().then(function (token) {
      if (!token) {
        // No token because the network is down is not an auth failure.
        return { status: navigator.onLine ? 401 : 0, body: null };
      }
      var body = new URLSearchParams();
      Object.keys(fields).forEach(function (key) { body.set(key, fields[key]); });
      body.set('_csrf_token', token);
      return fetch(url, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'Accept': 'application/json'
        },
        body: body.toString()
      }).then(function (response) {
        return response.json().catch(function () { return null; }).then(function (parsed) {
          return { status: response.status, body: parsed };
        });
      });
    }).catch(function () {
      return { status: 0, body: null }; // network failure
    });
  }

  // ------------------------------------------------------- device + lease
  function ensureDevice() {
    return metaGet('device').then(function (device) {
      var deviceUid = device && device.device_uid ? device.device_uid : uuid();
      return postForm('/sync/devices', {
        device_uid: deviceUid,
        name: 'PWA ' + (navigator.platform || 'browser')
      }).then(function (result) {
        if (result.status === 0) { return device; } // offline: keep the stored lease
        if (!result.body || !result.body.ok) {
          return setState({ needsAuth: true }).then(function () { return null; });
        }
        var registered = {
          device_uid: result.body.device.device_uid,
          device_id: result.body.device.id,
          lease: result.body.lease,
          lease_expires_at: result.body.device.lease_expires_at
        };
        return metaSet('device', registered).then(function () {
          return setState({ needsAuth: false });
        }).then(function () { return registered; });
      });
    });
  }

  function setState(patch) {
    return metaGet('state').then(function (state) {
      var next = Object.assign({
        sequence: 0, lastPullAt: null, lastPushAt: null, needsAuth: false
      }, state || {}, patch);
      return metaSet('state', next).then(function () { return next; });
    });
  }

  function leaseAllows(device, action) {
    if (!device || !device.lease) { return 'no_lease'; }
    var expires = Date.parse(String(device.lease_expires_at || '').replace(' ', 'T'));
    if (!isFinite(expires) || expires <= Date.now()) { return 'lease_expired'; }
    var operations = device.lease.operations || [];
    if (operations.indexOf(action) === -1) { return 'not_permitted'; }
    return null;
  }

  // --------------------------------------------------------------- pull
  function pullLoop(device) {
    return metaGet('state').then(function (state) {
      var since = (state && state.sequence) || 0;
      var origin = (state && state.origin) || null;
      var pulled = 0;
      function step() {
        var url = '/sync/pull?device_uid=' + encodeURIComponent(device.device_uid) +
          '&since=' + since + '&limit=' + PULL_LIMIT;
        return getJson(url).then(function (result) {
          if (result.status === 401 || result.status === 403) {
            return setState({ needsAuth: true }).then(function () {
              return { pulled: pulled, auth: false };
            });
          }
          if (result.status !== 200 || !result.body || !result.body.ok) {
            return { pulled: pulled, auth: true };
          }
          var body = result.body;
          // Split-horizon: the same hostname may answer from the cloud or the
          // school gateway, each with its own sequence space. Re-baseline when
          // the origin changes or the log regressed (fresh/replaced gateway).
          var bodyOrigin = body.origin || null;
          if (since > 0 && bodyOrigin && origin && bodyOrigin !== origin) {
            since = 0;
            origin = bodyOrigin;
            return step();
          }
          if ((body.sequence || 0) < since) {
            since = 0;
            return step();
          }
          origin = bodyOrigin || origin;
          return applyChanges(body.changes || []).then(function () {
            pulled += (body.changes || []).length;
            since = Math.max(since, body.scanned_through || 0);
            if (body.has_more) { return step(); }
            return setState({
              sequence: since,
              origin: origin,
              lastPullAt: new Date().toISOString(),
              needsAuth: false
            }).then(function () { return { pulled: pulled, auth: true }; });
          });
        }).catch(function () { return { pulled: pulled, auth: true }; });
      }
      return step();
    });
  }

  // --------------------------------------------------------------- push
  function pushBatch(device) {
    return outboxAll().then(function (rows) {
      var now = Date.now();
      var due = rows.filter(function (row) {
        return row.status === 'queued' && (row.next_attempt_at || 0) <= now;
      }).sort(function (a, b) { return a.created_at - b.created_at; }).slice(0, PUSH_BATCH);
      if (!due.length) { return { pushed: 0, accepted: 0, conflicted: 0, rejected: 0 }; }

      var operations = due.map(function (row) {
        var op = { operation_id: row.operation_id, action: row.action, payload: row.payload };
        if (row.base_version) { op.base_version = row.base_version; }
        return op;
      });
      return postForm('/sync/push', {
        device_uid: device.device_uid,
        operations: JSON.stringify(operations)
      }).then(function (result) {
        if (result.status === 0) {
          // Network lost mid-push: back off, keep every operation queued.
          return Promise.all(due.map(function (row) {
            row.attempts = (row.attempts || 0) + 1;
            row.next_attempt_at = Date.now() +
              Math.min(30000 * Math.pow(2, row.attempts - 1), MAX_BACKOFF_MS);
            return outboxPut(row);
          })).then(function () {
            return { pushed: 0, accepted: 0, conflicted: 0, rejected: 0, network: true };
          });
        }
        if (result.status === 401 || result.status === 403) {
          return setState({ needsAuth: true }).then(function () {
            return { pushed: 0, accepted: 0, conflicted: 0, rejected: 0, auth: false };
          });
        }
        if (!result.body || !result.body.ok || !Array.isArray(result.body.results)) {
          return { pushed: 0, accepted: 0, conflicted: 0, rejected: 0 };
        }
        var byId = {};
        due.forEach(function (row) { byId[row.operation_id] = row; });
        var counts = { pushed: result.body.results.length, accepted: 0, conflicted: 0, rejected: 0 };
        var chain = Promise.resolve();
        result.body.results.forEach(function (outcome) {
          chain = chain.then(function () {
            var row = byId[outcome.operation_id];
            if (!row) { return null; }
            row.status = outcome.status === 'accepted' ? 'accepted'
              : outcome.status === 'conflicted' ? 'conflicted' : 'rejected';
            row.result = outcome.result || null;
            row.conflict = outcome.conflict || null;
            row.processed_at = new Date().toISOString();
            if (row.status === 'accepted') { counts.accepted++; }
            else if (row.status === 'conflicted') { counts.conflicted++; }
            else { counts.rejected++; }
            return outboxPut(row);
          });
        });
        return chain.then(function () {
          return setState({ lastPushAt: new Date().toISOString() })
            .then(function () { return pruneOutbox(); })
            .then(function () { return counts; });
        });
      });
    });
  }

  function pruneOutbox() {
    return outboxAll().then(function (rows) {
      var settled = rows.filter(function (row) {
        return row.status === 'accepted' || row.status === 'closed';
      }).sort(function (a, b) {
        return Date.parse(b.processed_at || 0) - Date.parse(a.processed_at || 0);
      });
      var drop = settled.filter(function (row, index) {
        return index >= ACCEPTED_KEEP_MAX ||
          Date.now() - Date.parse(row.processed_at || 0) > ACCEPTED_KEEP_MS;
      });
      return Promise.all(drop.map(function (row) { return outboxDelete(row.operation_id); }));
    });
  }

  // ----------------------------------------------------------- sync cycle
  function withSyncLock(task, ifAvailable) {
    if (navigator.locks && typeof navigator.locks.request === 'function') {
      return navigator.locks.request(
        LOCK_NAME,
        { mode: 'exclusive', ifAvailable: !!ifAvailable },
        function (lock) { return lock ? task() : null; }
      ).catch(function () { return null; });
    }
    return task();
  }

  var syncing = false;
  function syncNow(manual) {
    if (purged || syncing || !navigator.onLine) { return Promise.resolve(null); }
    syncing = true;
    return withSyncLock(function () {
      return ensureDevice().then(function (device) {
        if (!device) { return { auth: false }; }
        return pullLoop(device).then(function (pullResult) {
          if (pullResult.auth === false) { return { auth: false, pulled: pullResult.pulled }; }
          return pushBatch(device).then(function (pushResult) {
            broadcast();
            return Object.assign({ auth: true }, pullResult, pushResult);
          });
        });
      });
    }, !manual).then(function (result) {
      syncing = false;
      return result;
    }, function () {
      syncing = false;
      return null;
    });
  }

  function broadcast() {
    if (channel) {
      try { channel.postMessage({ type: 'changed' }); } catch (error) { /* tab closing */ }
    }
  }

  // ------------------------------------------------------------- enqueue
  function enqueue(action, payload, options) {
    options = options || {};
    if (purged) { return Promise.resolve({ ok: false, error: 'purged' }); }
    return metaGet('device').then(function (device) {
      var refusal = leaseAllows(device, action);
      if (refusal) { return { ok: false, error: refusal }; }
      var row = {
        operation_id: uuid(),
        action: action,
        payload: payload,
        base_version: options.baseVersion || null,
        label: options.label || null,
        status: 'queued',
        result: null,
        conflict: null,
        attempts: 0,
        next_attempt_at: 0,
        created_at: Date.now()
      };
      return outboxPut(row).then(function () {
        broadcast();
        if (navigator.onLine) { syncNow(false); }
        return { ok: true, operation_id: row.operation_id };
      });
    }).catch(function () { return { ok: false, error: 'storage_unavailable' }; });
  }

  function discard(operationId) {
    return outboxDelete(operationId).then(function () { broadcast(); });
  }

  function resolve(operationId, resolution) {
    return metaGet('device').then(function (device) {
      return postForm('/sync/resolve', {
        device_uid: device ? device.device_uid : '',
        operation_id: operationId,
        resolution: resolution
      }).then(function (result) {
        if (!result.body || !result.body.ok) {
          return { ok: false, error: (result.body && result.body.error) || 'resolve_failed' };
        }
        return outboxAll().then(function (rows) {
          var row = rows.filter(function (candidate) {
            return candidate.operation_id === operationId;
          })[0];
          if (row) {
            row.status = resolution === 'accept_local' ? 'accepted' : 'closed';
            row.resolution = resolution;
            row.result = result.body.result || row.result;
            row.processed_at = new Date().toISOString();
            return outboxPut(row).then(function () { broadcast(); return { ok: true }; });
          }
          broadcast();
          return { ok: true };
        });
      });
    });
  }

  function status() {
    return Promise.all([metaGet('device'), metaGet('state'), outboxAll()]).then(function (parts) {
      var device = parts[0];
      var state = parts[1] || {};
      var rows = parts[2];
      var counts = { queued: 0, accepted: 0, rejected: 0, conflicted: 0, closed: 0 };
      rows.forEach(function (row) { counts[row.status] = (counts[row.status] || 0) + 1; });
      var expires = device ? Date.parse(String(device.lease_expires_at || '').replace(' ', 'T')) : NaN;
      return {
        device: device,
        state: state,
        counts: counts,
        online: navigator.onLine,
        leaseValid: isFinite(expires) && expires > Date.now()
      };
    });
  }

  function purge() {
    purged = true;
    return new Promise(function (resolve) {
      try {
        var request = indexedDB.deleteDatabase(DB_NAME);
        request.onsuccess = function () { resolve(true); };
        request.onerror = function () { resolve(false); };
        request.onblocked = function () { resolve(false); };
      } catch (error) { resolve(false); }
    }).then(function (done) {
      broadcast();
      return done;
    });
  }

  // ------------------------------------------- offline attendance capture
  function toast(message, kind) {
    var host = document.querySelector('.n-toast-host');
    if (!host) {
      host = document.createElement('div');
      host.className = 'n-toast-host';
      host.setAttribute('aria-live', 'polite');
      document.body.appendChild(host);
    }
    var el = document.createElement('div');
    el.className = 'alert alert-' + (kind || 'success') + ' n-queue-toast';
    el.textContent = message;
    host.appendChild(el);
    window.setTimeout(function () { el.remove(); }, 8000);
  }

  function captureAttendance(form) {
    var data = new FormData(form);
    var classId = parseInt(data.get('class_id'), 10);
    var date = String(data.get('date') || '');
    var yearId = parseInt(form.getAttribute('data-year-id') || '0', 10);
    if (!classId || !date || !yearId) { return; }

    var marks = [];
    data.forEach(function (value, key) {
      var match = key.match(/^statuses\[(\d+)\]$/);
      if (match) {
        var studentId = parseInt(match[1], 10);
        var notes = String(data.get('notes[' + match[1] + ']') || '');
        // Only changed marks become operations: the sheet renders a baseline
        // (data-initial-status/notes), and re-queueing untouched rows would
        // manufacture conflicts against the server's own earlier copy.
        var group = form.querySelector('[data-student-id="' + studentId + '"]');
        if (group && String(value) === group.getAttribute('data-initial-status') &&
            notes === (group.getAttribute('data-initial-notes') || '')) {
          return;
        }
        marks.push({ student_id: studentId, status: String(value), notes: notes });
      }
    });
    if (!marks.length) {
      toast(t('لا توجد تغييرات جديدة لحفظها.', 'No new changes to save.'), 'info');
      return;
    }

    var chain = Promise.resolve();
    var queued = 0;
    var refused = null;
    marks.forEach(function (mark) {
      chain = chain.then(function () {
        return enqueue('attendance.record', {
          academic_year_id: yearId,
          class_id: classId,
          student_id: mark.student_id,
          record_date: date,
          status: mark.status,
          notes: mark.notes || null
        }, {
          label: {
            ar: 'حضور — صف ' + classId + ' — ' + date,
            en: 'Attendance — class ' + classId + ' — ' + date
          }
        }).then(function (result) {
          if (result.ok) { queued++; } else { refused = result.error; }
        });
      });
    });
    chain.then(function () {
      if (queued > 0) {
        toast(t(
          'حُفظت ' + queued + ' علامة محليًا على هذا الجهاز. لم تُعتمد بعد — ستُرسل إلى الخادم عند عودة الاتصال.',
          queued + ' mark(s) saved locally on this device. Not confirmed yet — they will be sent to the server when the connection returns.'
        ), 'warning');
      }
      if (refused) {
        toast(t(
          'تعذّر حفظ بعض العلامات محليًا (' + refused + '). اتصل بالشبكة وسجّل الدخول من جديد.',
          'Some marks could not be saved locally (' + refused + '). Reconnect and sign in again.'
        ), 'danger');
      }
    });
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-sync-attendance')) {
      return;
    }
    if (navigator.onLine) { return; } // connected: the normal server path runs
    event.preventDefault();
    event.stopPropagation();
    captureAttendance(form);
  }, true);

  // ------------------------------------------------------------ lifecycle
  window.addEventListener('online', function () { syncNow(false); });
  if (channel) {
    channel.onmessage = function (event) {
      if (event && event.data && event.data.type === 'changed' && navigator.onLine) {
        syncNow(false);
      }
    };
  }

  var ready = new Promise(function (resolve) {
    function start() {
      syncNow(false).then(function () { resolve(true); }, function () { resolve(false); });
      window.setInterval(function () {
        if (navigator.onLine) { syncNow(false); }
      }, 60000);
    }
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', start);
    } else {
      start();
    }
  });

  window.NizamSync = {
    ready: ready,
    syncNow: function () { return syncNow(true); },
    status: status,
    entities: entitiesAll,
    outbox: outboxAll,
    enqueue: enqueue,
    discard: discard,
    resolve: resolve,
    purge: purge,
    uuid: uuid
  };
})();