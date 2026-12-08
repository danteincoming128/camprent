/* Use case 5 — preset periode. */
(function () {
  'use strict';
  var f = document.querySelector('[data-filter-laporan]');
  if (!f) return;
  var iso = function (d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
  f.querySelectorAll('[data-preset]').forEach(function (b) {
    b.addEventListener('click', function () {
      var now = new Date(), m, s = new Date();
      var p = b.dataset.preset;
      if (p === 'bulan') m = new Date(now.getFullYear(), now.getMonth(), 1);
      else if (p === 'tahunlalu') { m = new Date(now.getFullYear() - 1, 0, 1); s = new Date(now.getFullYear() - 1, 11, 31); }
      else { m = new Date(); m.setDate(m.getDate() - (+p - 1)); }
      f.querySelector('[name="mulai"]').value = iso(m);
      f.querySelector('[name="selesai"]').value = iso(s);
      f.submit();
    });
  });
})();
