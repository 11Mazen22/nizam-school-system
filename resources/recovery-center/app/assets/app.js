/*
 * Nizam Recovery Center -- progressive enhancement only.
 * Everything here is optional: the forms work with JavaScript disabled.
 */
(function () {
  'use strict';

  var copiedLabel = (document.body && document.body.dataset.copied) || 'Copied';

  document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
    var input = document.getElementById(button.getAttribute('data-toggle-password'));
    if (!input) return;

    button.addEventListener('click', function () {
      var showing = input.type === 'text';
      input.type = showing ? 'password' : 'text';
      button.setAttribute('aria-pressed', showing ? 'false' : 'true');
      input.focus();
      try {
        input.setSelectionRange(input.value.length, input.value.length);
      } catch (error) {
        /* type=password does not support selection in every browser */
      }
    });
  });

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.style.position = 'fixed';
      area.style.opacity = '0';
      document.body.appendChild(area);
      area.select();
      try {
        document.execCommand('copy') ? resolve() : reject(new Error('copy failed'));
      } catch (error) {
        reject(error);
      } finally {
        document.body.removeChild(area);
      }
    });
  }

  document.querySelectorAll('[data-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
      var value = button.getAttribute('data-copy') || '';
      if (!value) return;
      copyText(value).then(function () {
        var label = button.querySelector('span');
        var original = label ? label.textContent : '';
        if (label) label.textContent = copiedLabel;
        button.classList.add('is-copied');
        window.setTimeout(function () {
          if (label) label.textContent = original;
          button.classList.remove('is-copied');
        }, 2200);
      }).catch(function () {
        /* Clipboard blocked: the code is on screen and selectable. */
      });
    });
  });

  document.querySelectorAll('[data-print]').forEach(function (button) {
    button.addEventListener('click', function () {
      window.print();
    });
  });

  // A second click while the reset is in flight could submit twice. Disabling
  // after the browser has accepted the submit prevents that; disabling inside
  // the submit handler itself can cancel the submit in older engines.
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function () {
      var submit = form.querySelector('button[type="submit"]');
      if (!submit || submit.disabled) return;
      window.requestAnimationFrame(function () {
        submit.disabled = true;
        submit.setAttribute('aria-busy', 'true');
      });
    });
  });
})();
