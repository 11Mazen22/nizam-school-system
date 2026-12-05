/*
 * Nizam sync workspace -- renders the device's local mirror and outbox.
 *
 * Everything on this page comes from IndexedDB through window.NizamSync, so
 * it works with the network cable pulled out (the shell itself is served
 * from the service worker cache after one online visit). The page never
 * pretends a queued operation is official: the badge says "local" until the
 * server's inbox has answered accepted for that exact operation_id.
 */
(function () {
  'use strict';

  var root = document.querySelector('[data-sync-workspace]');
  if (!root || !window.NizamSync) { return; }

  var strings = {};
  try { strings = JSON.parse(root.getAttribute('data-sync-i18n') || '{}'); } catch (e) { strings = {}; }
  var entityLabels = {};
  try { entityLabels = JSON.parse(root.getAttribute('data-entity-labels') || '{}'); } catch (e) { entityLabels = {}; }
  var canResolve = root.getAttribute('data-can-resolve') === '1';

  function isEnglish() {
    return (document.documentElement.lang || 'ar').toLowerCase().indexOf('en') === 0;
  }
  function s(key, fallback) { return strings[key] || fallback; }
  function label(type) { return entityLabels[type] || type; }

  function formatWhen(value) {
    if (!value) { return s('never_synced', 'Never'); }
    var ms = typeof value === 'number' ? value : Date.parse(String(value).replace(' ', 'T'));
    if (!isFinite(ms)) { return String(value); }
    try {
      return new Date(ms).toLocaleString(isEnglish() ? 'en-GB' : 'ar-EG', {
        dateStyle: 'medium', timeStyle: 'short'
      });
    } catch (error) { return new Date(ms).toLocaleString(); }
  }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) { node.className = className; }
    if (text !== undefined && text !== null) { node.textContent = String(text); }
    return node;
  }

  var STATUS_BADGES = {
    queued: { cls: 'warning', key: 'status_queued', fallback: 'Local — awaiting send' },
    accepted: { cls: 'success', key: 'status_accepted', fallback: 'Confirmed by server' },
    rejected: { cls: 'danger', key: 'status_rejected', fallback: 'Rejected' },
    conflicted: { cls: 'danger', key: 'status_conflicted', fallback: 'Conflict — needs review' },
    closed: { cls: 'secondary', key: 'status_closed', fallback: 'Closed by decision' }
  };

  function renderStatus() {
    return window.NizamSync.status().then(function (state) {
      var host = root.querySelector('[data-sync-status]');
      if (!host) { return; }
      host.querySelector('[data-field="device"]').textContent =
        state.device ? state.device.device_uid : s('no_device', 'Not registered');
      host.querySelector('[data-field="lease"]').textContent =
        state.device ? formatWhen(state.device.lease_expires_at) : '—';
      host.querySelector('[data-field="last-sync"]').textContent = formatWhen(state.state.lastPullAt);
      host.querySelector('[data-field="sequence"]').textContent = String(state.state.sequence || 0);
      host.querySelector('[data-field="pending"]').textContent = String(state.counts.queued || 0);

      var leaseBadge = host.querySelector('[data-field="lease-state"]');
      leaseBadge.textContent = state.leaseValid
        ? s('lease_valid', 'Valid') : s('lease_expired', 'Expired — reconnect to renew');
      leaseBadge.className = 'badge ' + (state.leaseValid ? 'bg-success' : 'bg-danger');

      var warning = root.querySelector('[data-sync-auth-warning]');
      if (warning) { warning.hidden = !state.state.needsAuth; }
      var offline = root.querySelector('[data-sync-offline-notice]');
      if (offline) { offline.hidden = state.online; }

      var entitySelect = root.querySelector('[data-sync-entity]');
      if (entitySelect) {
        return window.NizamSync.entities().then(function (rows) {
          var counts = {};
          rows.forEach(function (row) {
            counts[row.entity_type] = (counts[row.entity_type] || 0) + 1;
          });
          var current = entitySelect.value;
          entitySelect.textContent = '';
          var types = Object.keys(counts).sort();
          if (!types.length) {
            var emptyOption = el('option', '', s('no_data', 'No local data yet — sync while online.'));
            emptyOption.value = '';
            entitySelect.appendChild(emptyOption);
            renderEntities([]);
            return;
          }
          types.forEach(function (type) {
            var option = el('option', '', label(type) + ' (' + counts[type] + ')');
            option.value = type;
            entitySelect.appendChild(option);
          });
          entitySelect.value = types.indexOf(current) !== -1 ? current : types[0];
          return renderEntities(rows.filter(function (row) {
            return row.entity_type === entitySelect.value;
          }));
        });
      }
    });
  }

  function renderEntities(rows) {
    var host = root.querySelector('[data-sync-entities]');
    if (!host) { return; }
    host.textContent = '';
    if (!rows.length) {
      host.appendChild(el('p', 'text-muted mb-0', s('no_data', 'No local data yet — sync while online.')));
      return;
    }
    var columns = [];
    rows.forEach(function (row) {
      Object.keys(row.payload || {}).forEach(function (key) {
        if (columns.indexOf(key) === -1 && columns.length < 7) { columns.push(key); }
      });
    });
    var table = el('table', 'table table-sm table-hover align-middle mb-0');
    var thead = el('thead', 'table-light');
    var headRow = el('tr');
    headRow.appendChild(el('th', '', '#'));
    columns.forEach(function (column) { headRow.appendChild(el('th', '', column)); });
    thead.appendChild(headRow);
    table.appendChild(thead);
    var tbody = el('tbody');
    rows.slice(0, 200).forEach(function (row) {
      var tr = el('tr');
      tr.appendChild(el('td', 'mono small text-muted', row.entity_id));
      columns.forEach(function (column) {
        var value = row.payload ? row.payload[column] : null;
        if (value !== null && typeof value === 'object') { value = JSON.stringify(value); }
        var td = el('td', 'small', value === null || value === undefined ? '' : value);
        td.style.maxWidth = '260px';
        td.style.overflow = 'hidden';
        td.style.textOverflow = 'ellipsis';
        td.style.whiteSpace = 'nowrap';
        tr.appendChild(td);
      });
      tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    var responsive = el('div', 'table-responsive');
    responsive.appendChild(table);
    host.appendChild(responsive);
    if (rows.length > 200) {
      host.appendChild(el('p', 'text-muted small mt-2 mb-0',
        s('truncated', 'Showing the first 200 rows.')));
    }
  }

  function renderOutbox() {
    return window.NizamSync.outbox().then(function (rows) {
      var host = root.querySelector('[data-sync-outbox]');
      var empty = root.querySelector('[data-sync-outbox-empty]');
      if (!host) { return; }
      host.textContent = '';
      rows.sort(function (a, b) { return b.created_at - a.created_at; });
      if (empty) { empty.hidden = rows.length > 0; }

      rows.forEach(function (row) {
        var item = el('li', 'list-group-item');
        var top = el('div', 'd-flex justify-content-between align-items-start gap-2 flex-wrap');
        var main = el('div');
        var title = row.label
          ? (isEnglish() ? row.label.en : row.label.ar) || row.action
          : row.action;
        main.appendChild(el('div', 'fw-semibold', title));
        main.appendChild(el('div', 'text-muted small',
          row.action + ' · ' + formatWhen(row.created_at) + ' · ' + row.operation_id.slice(0, 8)));
        top.appendChild(main);

        var badgeInfo = STATUS_BADGES[row.status] || STATUS_BADGES.queued;
        top.appendChild(el('span', 'badge bg-' + badgeInfo.cls, s(badgeInfo.key, badgeInfo.fallback)));
        item.appendChild(top);

        if (row.status === 'rejected' && row.result && row.result.error) {
          item.appendChild(el('div', 'small text-danger mt-1',
            s('error_label', 'Error') + ': ' + row.result.error));
        }
        if (row.status === 'conflicted' && row.conflict) {
          var detail = el('div', 'small mt-1');
          detail.appendChild(el('span', 'text-danger fw-semibold',
            s('conflict_reason', 'Conflict') + ': ' + (row.conflict.reason || 'unknown')));
          if (row.conflict.server) {
            var serverText = Object.keys(row.conflict.server).slice(0, 8).map(function (key) {
              return key + '=' + row.conflict.server[key];
            }).join(' · ');
            detail.appendChild(el('div', 'text-muted', s('server_row', 'Server row') + ': ' + serverText));
          }
          item.appendChild(detail);
        }
        if (row.status === 'accepted' && row.result && row.result.entity_id) {
          item.appendChild(el('div', 'small text-success mt-1',
            s('server_id', 'Server record') + ' #' + row.result.entity_id));
        }

        var actions = el('div', 'd-flex gap-2 mt-2 flex-wrap');
        if (row.status === 'conflicted' && canResolve) {
          var accept = el('button', 'btn btn-sm btn-outline-primary', s('accept_local', 'Apply local version'));
          accept.type = 'button';
          accept.addEventListener('click', function () {
            accept.disabled = true;
            window.NizamSync.resolve(row.operation_id, 'accept_local').then(renderAll);
          });
          var keep = el('button', 'btn btn-sm btn-outline-secondary', s('keep_server', 'Keep server version'));
          keep.type = 'button';
          keep.addEventListener('click', function () {
            keep.disabled = true;
            window.NizamSync.resolve(row.operation_id, 'keep_server').then(renderAll);
          });
          actions.appendChild(accept);
          actions.appendChild(keep);
        }
        if (row.status === 'queued' || row.status === 'rejected' || row.status === 'conflicted') {
          var discard = el('button', 'btn btn-sm btn-outline-danger', s('discard', 'Discard'));
          discard.type = 'button';
          discard.addEventListener('click', function () {
            if (window.confirm(s('discard_confirm', 'Discard this operation? It will never be sent.'))) {
              window.NizamSync.discard(row.operation_id).then(renderAll);
            }
          });
          actions.appendChild(discard);
        }
        if (actions.childNodes.length) { item.appendChild(actions); }
        host.appendChild(item);
      });
    });
  }

  function renderAll() {
    return Promise.all([renderStatus(), renderOutbox()]);
  }

  var syncButton = root.querySelector('[data-sync-now]');
  if (syncButton) {
    syncButton.addEventListener('click', function () {
      syncButton.disabled = true;
      window.NizamSync.syncNow().then(function () {
        syncButton.disabled = false;
        return renderAll();
      }, function () { syncButton.disabled = false; });
    });
  }
  var entitySelect = root.querySelector('[data-sync-entity]');
  if (entitySelect) {
    entitySelect.addEventListener('change', function () {
      window.NizamSync.entities(entitySelect.value).then(renderEntities);
    });
  }

  try {
    var channel = new BroadcastChannel('nizam-sync');
    channel.onmessage = function (event) {
      if (event && event.data && event.data.type === 'changed') { renderAll(); }
    };
  } catch (error) { /* no cross-tab signal; manual refresh still works */ }
  window.addEventListener('online', function () {
    window.setTimeout(renderAll, 1500);
  });

  window.NizamSync.ready.then(renderAll);
})();