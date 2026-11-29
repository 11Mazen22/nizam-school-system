/*
 * The Recovery Card is an independent printable document. Printing is wired
 * from a file rather than an inline onclick because the application's CSP
 * keeps script-src at 'self'.
 */
(function () {
  'use strict';

  document.querySelectorAll('[data-print-card], [data-print-temp]').forEach(function (button) {
    button.addEventListener('click', function () {
      window.print();
    });
  });
})();
