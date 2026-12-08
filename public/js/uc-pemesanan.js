/* Use case 1 — wizard pemesanan.
 * Langkah 1: data (D1 divalidasi server saat cek) · 2: pilih alat · 3: cek ketersediaan (D2) + biaya (A9)
 * · 4: konfirmasi (A11) -> submit (A12/A13). Cabang [Tidak] pada D3 -> Flow Final.
 */
(function () {
  'use strict';
  var cfgEl = document.getElementById('pemesanan-data');
  var form = document.querySelector('[data-wizard]');
  if (!cfgEl || !form) return;

  var cfg = JSON.parse(cfgEl.textContent);
  var rp = window.CampRent.rupiah;
  var alat = {};
  cfg.alat.forEach(function (a) { alat[a.id] = a; });
  var qty = {};
  Object.keys(cfg.old || {}).forEach(function (id) { if (alat[id]) qty[id] = cfg.old[id]; });
  var stok = {};
  var hasilCek = null;
  var step = 1;
  var awal = true;

  var $ = function (s, r) { return (r || form).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || form).querySelectorAll(s)); };
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };

  function tanggal() { return { mulai: $('#tanggal_ambil').value, selesai: $('#tanggal_kembali').value }; }
  function lama() {
    var t = tanggal();
    if (!t.mulai || !t.selesai) return 0;
    var d = (new Date(t.selesai) - new Date(t.mulai)) / 86400000;
    return d < 0 ? 0 : Math.max(1, Math.round(d));
  }
  function fmtTgl(s) {
    if (!s) return '-';
    var d = new Date(s + 'T00:00:00');
    return d.toLocaleDateString('id-ID', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' });
  }

  /* ---------------- navigasi langkah */
  function ke(n) {
    step = n;
    $$('[data-step]').forEach(function (s) { s.hidden = String(s.dataset.step) !== String(n); });
    document.querySelectorAll('[data-step-dot]').forEach(function (li) {
      var k = +li.dataset.stepDot;
      li.classList.toggle('aktif', k === n);
      li.classList.toggle('selesai', typeof n === 'number' && k < n);
    });
    var btn = document.querySelector('[data-diagram-open]');
    if (btn) btn.dataset.highlight = ({ 1: 'M1,A1,A2,A3,D1', 2: 'A1', 3: 'A6,D2,A9,A10', 4: 'A11,A12,A13,A14', final: 'D3,FF' })[n] || '';
    var chip = document.querySelector('.posisi-alur');
    if (chip && btn) chip.innerHTML = 'Posisi di diagram: ' + btn.dataset.highlight.split(',').map(function (x) { return '<span class="node-chip">' + x + '</span>'; }).join('');
    if (!awal) window.scrollTo({ top: form.getBoundingClientRect().top + window.scrollY - 140, behavior: 'smooth' });
    awal = false;
  }

  $$('[data-next]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (step === 1) { if (validasiLokal()) { ke(2); muatStok(); } }
      else if (step === 2) {
        if (!Object.keys(qty).some(function (k) { return qty[k] > 0; })) { tampilErr({ items: ['Pilih minimal satu peralatan.'] }); return; }
        tampilErr({});
        ke(3); cek();
      }
      else if (step === 3) { isiKonfirmasi(); ke(4); }
    });
  });
  $$('[data-prev]').forEach(function (b) { b.addEventListener('click', function () { ke(step - 1); }); });
  var ulang = $('[data-ulang]');
  if (ulang) ulang.addEventListener('click', function () { qty = {}; renderQty(); ke(1); });

  /* ---------------- langkah 1: validasi ringan di browser (server tetap memvalidasi D1) */
  function validasiLokal() {
    var e = {};
    if ($('#nama_pelanggan').value.trim().length < 3) e.nama_pelanggan = ['Nama pelanggan minimal 3 huruf.'];
    if (!/^[0-9+\-\s]{8,20}$/.test($('#no_hp').value.trim())) e.no_hp = ['Nomor HP 8–20 digit.'];
    var t = tanggal();
    if (!t.mulai) e.tanggal_ambil = ['Tanggal ambil wajib diisi.'];
    if (!t.selesai) e.tanggal_kembali = ['Tanggal kembali wajib diisi.'];
    if (t.mulai && t.selesai && t.selesai < t.mulai) e.tanggal_kembali = ['Tanggal kembali tidak boleh sebelum tanggal ambil.'];
    tampilErr(e);
    return !Object.keys(e).length;
  }

  function tampilErr(errors) {
    $$('[data-err]').forEach(function (s) { s.textContent = ''; });
    $$('.input.is-invalid').forEach(function (i) { i.classList.remove('is-invalid'); });
    var d1 = $('[data-d1-alert]');
    var list = $('[data-d1-list]');
    list.innerHTML = '';
    var adaD1 = false;
    Object.keys(errors).forEach(function (k) {
      var kunci = k.indexOf('items') === 0 ? 'items' : k;
      var slot = $('[data-err="' + kunci + '"]');
      if (slot) slot.textContent = errors[k][0];
      var inp = form.querySelector('[name="' + kunci + '"]');
      if (inp) inp.classList.add('is-invalid');
      if (kunci !== 'items') { adaD1 = true; list.insertAdjacentHTML('beforeend', '<li>' + esc(errors[k][0]) + '</li>'); }
    });
    d1.classList.toggle('hidden', !adaD1);
  }

  /* ---------------- langkah 2: kartu peralatan */
  $$('[data-alat]').forEach(function (card) {
    var id = card.dataset.alat;
    card.querySelector('[data-plus]').addEventListener('click', function () {
      var maks = stok[id] !== undefined ? stok[id] : alat[id].stok;
      if ((qty[id] || 0) < maks) { qty[id] = (qty[id] || 0) + 1; renderQty(); }
    });
    card.querySelector('[data-min]').addEventListener('click', function () {
      if (qty[id] > 0) { qty[id] -= 1; if (!qty[id]) delete qty[id]; renderQty(); }
    });
  });

  $$('[data-filter] [data-kat]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      $$('[data-filter] [data-kat]').forEach(function (c) { c.classList.toggle('aktif', c === chip); });
      $$('[data-alat]').forEach(function (card) { card.hidden = !!chip.dataset.kat && card.dataset.kategori !== chip.dataset.kat; });
    });
  });

  function muatStok() {
    var t = tanggal();
    $('[data-periode-info]').textContent = 'Stok untuk ' + fmtTgl(t.mulai) + ' – ' + fmtTgl(t.selesai);
    fetch(cfg.stokUrl + '?mulai=' + encodeURIComponent(t.mulai) + '&selesai=' + encodeURIComponent(t.selesai), { headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d) { stok = d.tersedia; renderQty(); } })
      .catch(function () { /* tetap pakai stok fisik */ });
  }

  function renderQty() {
    $$('[data-alat]').forEach(function (card) {
      var id = card.dataset.alat;
      var n = qty[id] || 0;
      var maks = stok[id] !== undefined ? stok[id] : alat[id].stok;
      card.querySelector('[data-qty]').textContent = n;
      card.querySelector('[data-min]').disabled = n <= 0;
      card.querySelector('[data-plus]').disabled = n >= maks;
      card.classList.toggle('dipilih', n > 0);
      card.classList.toggle('habis', maks <= 0 && n === 0);
      var b = card.querySelector('[data-stok]');
      if (stok[id] !== undefined) {
        b.textContent = maks > 0 ? 'Tersedia ' + maks : 'Tidak tersedia';
        b.className = 'badge ' + (maks > 0 ? 'badge-ok' : 'badge-danger');
      }
    });
    renderStruk();
  }

  function renderStruk() {
    var t = tanggal();
    var L = lama();
    $('[data-struk-periode]', document).textContent = t.mulai && t.selesai ? fmtTgl(t.mulai) + ' → ' + fmtTgl(t.selesai) : 'Pilih tanggal';
    $('[data-struk-lama]', document).textContent = (L || '–') + ' hari';
    var ul = $('[data-struk-list]', document);
    var total = 0;
    var ids = Object.keys(qty).filter(function (k) { return qty[k] > 0; });
    ul.innerHTML = ids.length ? ids.map(function (id) {
      var sub = alat[id].harga * qty[id] * (L || 1);
      total += sub;
      return '<li><span>' + alat[id].emoji + ' ' + qty[id] + '× ' + esc(alat[id].nama) + '</span><span>' + rp(sub) + '</span></li>';
    }).join('') : '<li class="muted">Belum ada peralatan.</li>';
    $('[data-struk-total]', document).textContent = rp(total);
    $('[data-struk-dp]', document).textContent = rp(Math.round(total * cfg.dpPersen / 100));
  }
  ['#tanggal_ambil', '#tanggal_kembali'].forEach(function (s) { $(s).addEventListener('change', function () { stok = {}; renderStruk(); }); });

  /* ---------------- langkah 3: cek ketersediaan (A6 -> D2) */
  function payload() {
    var fd = new FormData();
    ['nama_pelanggan', 'no_hp', 'email', 'tanggal_ambil', 'tanggal_kembali', 'catatan'].forEach(function (n) {
      fd.append(n, form.querySelector('[name="' + n + '"]').value);
    });
    Object.keys(qty).filter(function (k) { return qty[k] > 0; }).forEach(function (id, i) {
      fd.append('items[' + i + '][equipment_id]', id);
      fd.append('items[' + i + '][jumlah]', qty[id]);
    });
    return fd;
  }

  function cek() {
    var box = $('[data-hasil]');
    var lanjut = $('[data-next-3]');
    lanjut.disabled = true;
    box.innerHTML = '<div class="empty"><span class="ikon">⏳</span>Memeriksa ketersediaan berdasarkan jenis, jumlah, dan tanggal… <span class="node-chip">A6</span></div>';
    fetch(cfg.cekUrl, {
      method: 'POST',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': window.CampRent.csrf() },
      body: payload(),
      credentials: 'same-origin'
    }).then(function (r) {
      return r.json().then(function (d) { return { status: r.status, data: d }; });
    }).then(function (res) {
      if (res.status === 422) {
        // D1 [Tidak Lengkap / Tidak Valid] -> A4 minta perbaiki -> M1
        tampilErr(res.data.errors || {});
        var adaD1 = Object.keys(res.data.errors || {}).some(function (k) { return k.indexOf('items') !== 0; });
        ke(adaD1 ? 1 : 2);
        return;
      }
      if (res.status !== 200) throw new Error(res.data.message || 'Gagal memeriksa ketersediaan.');
      hasilCek = res.data;
      tampilHasil(res.data);
    }).catch(function (err) {
      box.innerHTML = '<div class="alert alert-error"><span class="alert-icon">⛔</span><div>' + esc(err.message) + '</div></div>';
    });
  }

  function tampilHasil(d) {
    var box = $('[data-hasil]');
    var lanjut = $('[data-next-3]');
    var r = d.rincian;

    if (!d.tersedia) {
      // D2 [Tidak Tersedia] -> A7 sampaikan -> A8 pilih alternatif -> D3 disepakati?
      var s = d.saran || {};
      var html = '<div class="hasil-gagal"><strong>⛔ [Tidak Tersedia]</strong> <span class="node-chip">A7</span> Peralatan atau jadwal tidak tersedia:<ul>' +
        d.kekurangan.map(function (k) { return '<li>' + k.emoji + ' <strong>' + esc(k.nama) + '</strong> — diminta ' + k.diminta + ', tersedia ' + k.tersedia + '</li>'; }).join('') +
        '</ul></div><h3>Pilih alternatif <span class="node-chip">A8</span></h3><div class="saran">';
      (s.jumlah || []).forEach(function (j) {
        html += '<div class="saran-item"><div><strong>Kurangi jumlah</strong><div class="small">' + esc(j.nama) + ' menjadi ' + j.jumlah + ' unit</div></div><button type="button" class="btn btn-sm btn-primary" data-saran-jumlah="' + j.equipment_id + ':' + j.jumlah + '">Pakai</button></div>';
      });
      (s.alat || []).forEach(function (a) {
        html += '<div class="saran-item"><div><strong>Ganti peralatan</strong><div class="small">' + esc(a.ganti_dari_nama) + ' → ' + a.emoji + ' ' + esc(a.nama) + ' (' + rp(a.harga) + '/hari)</div></div><button type="button" class="btn btn-sm btn-primary" data-saran-alat="' + a.ganti_dari + ':' + a.equipment_id + ':' + a.jumlah + '">Pakai</button></div>';
      });
      if (s.tanggal) {
        html += '<div class="saran-item"><div><strong>Geser tanggal</strong><div class="small">' + fmtTgl(s.tanggal.mulai) + ' – ' + fmtTgl(s.tanggal.selesai) + ' (semua peralatan tersedia)</div></div><button type="button" class="btn btn-sm btn-primary" data-saran-tanggal="' + s.tanggal.mulai + ':' + s.tanggal.selesai + '">Pakai</button></div>';
      }
      if (!(s.jumlah || []).length && !(s.alat || []).length && !s.tanggal) html += '<div class="muted small">Tidak ada alternatif otomatis. Ubah pilihan secara manual.</div>';
      html += '</div><div class="row" style="margin-top:1rem"><span class="small muted">D3 · Alternatif disepakati?</span>' +
        '<button type="button" class="btn btn-sm" data-prev-manual>[Ya] Ubah manual</button>' +
        '<button type="button" class="btn btn-sm btn-danger" data-tolak>[Tidak] Tidak ada kesepakatan</button></div>';
      box.innerHTML = html;

      box.querySelectorAll('[data-saran-jumlah]').forEach(function (b) {
        b.addEventListener('click', function () { var p = b.dataset.saranJumlah.split(':'); qty[p[0]] = +p[1]; if (!qty[p[0]]) delete qty[p[0]]; renderQty(); cek(); });
      });
      box.querySelectorAll('[data-saran-alat]').forEach(function (b) {
        b.addEventListener('click', function () { var p = b.dataset.saranAlat.split(':'); delete qty[p[0]]; qty[p[1]] = (qty[p[1]] || 0) + (+p[2]); renderQty(); cek(); });
      });
      box.querySelectorAll('[data-saran-tanggal]').forEach(function (b) {
        b.addEventListener('click', function () { var p = b.dataset.saranTanggal.split(':'); $('#tanggal_ambil').value = p[0]; $('#tanggal_kembali').value = p[1]; stok = {}; renderStruk(); cek(); });
      });
      box.querySelector('[data-prev-manual]').addEventListener('click', function () { ke(2); muatStok(); });
      box.querySelector('[data-tolak]').addEventListener('click', function () { ke('final'); });
      return;
    }

    // D2 [Tersedia] -> A9 hitung biaya -> A10 tampilkan rincian
    box.innerHTML = '<div class="hasil-ok"><strong>✅ [Tersedia]</strong> Semua peralatan tersedia untuk ' + fmtTgl(r && d.items.length ? tanggal().mulai : '') + ' – ' + fmtTgl(tanggal().selesai) + '. <span class="node-chip">A9</span> <span class="node-chip">A10</span></div>' +
      '<div class="table-wrap"><table class="table"><thead><tr><th>Peralatan</th><th class="num">Jumlah</th><th class="num">Harga/hari</th><th class="num">Hari</th><th class="num">Subtotal</th></tr></thead><tbody>' +
      r.items.map(function (i) { return '<tr><td>' + i.emoji + ' ' + esc(i.nama) + '</td><td class="num">' + i.jumlah + '</td><td class="num">' + rp(i.harga_per_hari) + '</td><td class="num">' + r.lama_sewa + '</td><td class="num"><strong>' + rp(i.subtotal) + '</strong></td></tr>'; }).join('') +
      '</tbody></table></div>' +
      '<div class="rincian-total"><div><small>Total biaya</small><strong>' + rp(r.total) + '</strong></div><div><small>DP ' + r.dp_persen + '%</small><strong>' + rp(r.dp) + '</strong></div><div><small>Sisa saat ambil</small><strong>' + rp(r.sisa) + '</strong></div></div>';
    lanjut.disabled = false;
    $('[data-struk-total]', document).textContent = rp(r.total);
    $('[data-struk-dp]', document).textContent = rp(r.dp);
  }

  /* ---------------- langkah 4: konfirmasi */
  function isiKonfirmasi() {
    var r = hasilCek.rincian;
    var t = tanggal();
    $('[data-konfirmasi]').innerHTML = '<dl class="kv">' +
      '<dt>Pelanggan</dt><dd>' + esc($('#nama_pelanggan').value) + ' · ' + esc($('#no_hp').value) + '</dd>' +
      '<dt>Tanggal</dt><dd>' + fmtTgl(t.mulai) + ' → ' + fmtTgl(t.selesai) + ' (' + r.lama_sewa + ' hari)</dd>' +
      '<dt>Peralatan</dt><dd>' + r.items.map(function (i) { return i.jumlah + '× ' + esc(i.nama); }).join(', ') + '</dd>' +
      '<dt>Total</dt><dd>' + rp(r.total) + '</dd>' +
      '<dt>DP ' + r.dp_persen + '%</dt><dd>' + rp(r.dp) + ' <span class="muted small">dibayar setelah pemesanan disimpan</span></dd></dl>';
    var hid = $('[data-hidden-items]');
    hid.innerHTML = '';
    r.items.forEach(function (i, k) {
      hid.insertAdjacentHTML('beforeend', '<input type="hidden" name="items[' + k + '][equipment_id]" value="' + i.equipment_id + '"><input type="hidden" name="items[' + k + '][jumlah]" value="' + i.jumlah + '">');
    });
    $('[data-setuju]').checked = false;
    $('[data-simpan]').disabled = true;
  }
  $('[data-setuju]').addEventListener('change', function (e) { $('[data-simpan]').disabled = !e.target.checked; });

  form.addEventListener('submit', function (e) {
    if (step !== 4 || !$('[data-setuju]').checked) e.preventDefault();
  });
  form.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.tagName === 'INPUT' && step !== 4) e.preventDefault();
  });

  renderQty();
  ke(1);
  if (document.querySelector('.alert-error') && Object.keys(qty).length) { ke(2); muatStok(); }
})();
