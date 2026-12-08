/* Use case 2 — kasir: tab, countdown QR, polling status tiap 2 detik. */
(function () {
  'use strict';
  var term = document.querySelector('[data-kasir]');
  if (!term) return;

  // Tab QRIS / Tunai / Cadangan
  var tabs = term.querySelectorAll('[data-tab]');
  function buka(nama) {
    tabs.forEach(function (t) { t.setAttribute('aria-selected', t.dataset.tab === nama ? 'true' : 'false'); });
    term.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.dataset.pane !== nama; });
    if (history.replaceState) {
      var u = new URL(location.href); u.searchParams.set('tab', nama); history.replaceState(null, '', u);
    }
  }
  tabs.forEach(function (t) { t.addEventListener('click', function () { buka(t.dataset.tab); }); });
  if (tabs.length) buka(term.dataset.tabAwal || 'qris');

  // QR aktif: countdown + polling
  var qr = term.querySelector('[data-qr]');
  if (!qr) return;
  var sisa = +qr.dataset.sisa;
  var cd = qr.querySelector('[data-countdown]');
  var selesai = false;
  var rp = window.CampRent.rupiah;

  function tampilWaktu() {
    if (selesai) return;
    if (sisa <= 0) { cd.textContent = '00:00'; return; }
    cd.textContent = String(Math.floor(sisa / 60)).padStart(2, '0') + ':' + String(sisa % 60).padStart(2, '0');
    sisa--;
    setTimeout(tampilWaktu, 1000);
  }
  tampilWaktu();

  function poll() {
    if (selesai) return;
    fetch(qr.dataset.statusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d) return;
        sisa = d.sisa_detik;
        if (d.berhasil) {
          selesai = true;
          qr.hidden = true;
          var ok = term.querySelector('[data-qr-berhasil]');
          ok.hidden = false;
          ok.querySelector('[data-qr-info]').textContent = 'Dikonfirmasi ' + (d.dikonfirmasi_oleh || '') + ' pukul ' + (d.paid_at || '') +
            '. Status pesanan: ' + d.booking_status_label + '.';
          var dib = document.querySelector('[data-live-dibayar]');
          var sis = document.querySelector('[data-live-sisa]');
          if (dib) dib.textContent = rp(d.total_dibayar);
          if (sis) sis.textContent = rp(d.sisa_tagihan);
          setTimeout(function () { location.href = location.pathname + '?tab=qris'; }, 3500);
        } else if (d.status === 'KEDALUWARSA' || d.status === 'DITOLAK') {
          selesai = true;
          qr.querySelector('.qr-device').style.opacity = '.35';
          qr.querySelector('[data-qr-status]').hidden = true;
          term.querySelector('[data-qr-gagal]').hidden = false;
        }
      })
      .catch(function () { /* jaringan putus sesaat — coba lagi */ })
      .then(function () { if (!selesai) setTimeout(poll, +qr.dataset.poll || 2000); });
  }
  setTimeout(poll, +qr.dataset.poll || 2000);
})();
