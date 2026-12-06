/**
 * Sign-in surface interactions: password reveal, submit lock, copy buttons.
 * External file because the application's CSP forbids inline scripts.
 */
(function () {
  document.querySelectorAll('[data-nz-reveal]').forEach(function (button) {
    button.addEventListener('click', function () {
      var input = document.getElementById(button.getAttribute('data-nz-reveal'));
      if (!input) { return; }
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  });

  document.querySelectorAll('form[data-nz-submit]').forEach(function (form) {
    form.addEventListener('submit', function () {
      var button = form.querySelector('.nz-submit');
      if (button && !button.disabled) {
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
      }
    });
  });

  document.querySelectorAll('[data-nz-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
      var text = button.getAttribute('data-nz-copy') || '';
      var done = function () {
        var label = button.textContent;
        button.textContent = button.getAttribute('data-copied') || label;
        window.setTimeout(function () { button.textContent = label; }, 1800);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done, function () {});
        return;
      }
      var field = document.createElement('textarea');
      field.value = text;
      field.setAttribute('readonly', 'readonly');
      field.style.position = 'absolute';
      field.style.insetInlineStart = '-9999px';
      document.body.appendChild(field);
      field.select();
      try { document.execCommand('copy'); done(); } catch (error) {}
      document.body.removeChild(field);
    });
  });
})();
