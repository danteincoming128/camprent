/* CampRent — skrip umum: navigasi, dropdown, modal diagram, input rupiah, konfirmasi. */
(function () {
  'use strict';

  window.CampRent = window.CampRent || {};

  var rupiah = function (n) {
    n = Math.round(Number(n) || 0);
    return 'Rp ' + n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  };
  window.CampRent.rupiah = rupiah;
  window.CampRent.csrf = function () {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  };

  // Menu ponsel
  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.querySelector('[data-nav]');
  if (toggle && nav) {
    toggle.addEventListener('click', function () { nav.classList.toggle('open'); });
  }

  // Dropdown "Operasional"
  document.querySelectorAll('[data-dropdown]').forEach(function (dd) {
    var btn = dd.querySelector('[data-dropdown-btn]');
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var buka = !dd.classList.contains('open');
      document.querySelectorAll('[data-dropdown].open').forEach(function (o) { o.classList.remove('open'); });
      dd.classList.toggle('open', buka);
      btn.setAttribute('aria-expanded', buka ? 'true' : 'false');
    });
  });
  document.addEventListener('click', function () {
    document.querySelectorAll('[data-dropdown].open').forEach(function (o) { o.classList.remove('open'); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('[data-dropdown].open').forEach(function (o) { o.classList.remove('open'); });
  });

  // Modal "Lihat Diagram Alur"
  var modal = document.getElementById('modal-diagram');
  if (modal) {
    var host = modal.querySelector('[data-modal-host]');
    var judul = modal.querySelector('#modal-diagram-judul');
    var link = modal.querySelector('[data-modal-link]');
    var cache = {};

    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-diagram-open]');
      if (!btn) return;
      e.preventDefault();
      var url = btn.dataset.url;
      var sorot = (btn.dataset.highlight || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
      judul.textContent = 'Activity Diagram — ' + (btn.dataset.judul || '');
      var slug = url.split('/').pop();
      if (link) link.href = link.href.split('#')[0] + '#' + slug;
      host.innerHTML = '<div class="dv-error" style="color:#9fb8a6">Memuat diagram…</div>';
      if (typeof modal.showModal === 'function') modal.showModal(); else modal.setAttribute('open', '');
      (cache[url] ? Promise.resolve(cache[url]) : window.DrawioViewer.load(url))
        .then(function (m) {
          cache[url] = m;
          window.DrawioViewer.createViewer(host, m, { highlight: sorot });
        })
        .catch(function (err) { host.innerHTML = '<div class="dv-error">' + err.message + '</div>'; });
    });

    modal.querySelector('[data-modal-close]').addEventListener('click', function () { modal.close(); });
    modal.addEventListener('click', function (e) { if (e.target === modal) modal.close(); });
  }

  // Input nominal rupiah: tampil "150.000", dikirim apa adanya (server membuang titik).
  document.querySelectorAll('input[data-rupiah]').forEach(function (inp) {
    var format = function () {
      var digit = inp.value.replace(/\D/g, '');
      inp.value = digit ? Number(digit).toLocaleString('id-ID') : '';
    };
    inp.addEventListener('input', format);
    format();
  });

  // Tombol isi nominal cepat
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-isi-nominal]');
    if (!b) return;
    var target = document.querySelector(b.dataset.target);
    if (target) {
      target.value = Number(b.dataset.isiNominal).toLocaleString('id-ID');
      target.dispatchEvent(new Event('input'));
      target.focus();
    }
  });

  // Konfirmasi sebelum submit
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    var f = e.target;
    if (f.dataset.confirm && !window.confirm(f.dataset.confirm)) {
      e.preventDefault();
      return;
    }
    var btn = f.querySelector('button[type="submit"]:not([data-no-lock])');
    if (btn && !f.dataset.noLock) {
      setTimeout(function () { btn.disabled = true; btn.classList.add('disabled'); }, 0);
    }
  });

  // Salin teks
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var teks = b.dataset.copy;
    var selesai = function () {
      var lama = b.textContent;
      b.textContent = 'Tersalin ✓';
      setTimeout(function () { b.textContent = lama; }, 1500);
    };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(teks).then(selesai);
    else {
      var ta = document.createElement('textarea');
      ta.value = teks; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); } catch (err) { /* abaikan */ }
      document.body.removeChild(ta); selesai();
    }
  });
})();
