/* Use case 4 — inspeksi pengembalian: hitung hilang/baik, biaya default (bisa diedit), D1/D2/D3. */
(function () {
  'use strict';
  var form = document.querySelector('[data-inspeksi]');
  if (!form) return;
  var tarif = JSON.parse(form.dataset.tarif);
  var rp = window.CampRent.rupiah;
  var rows = Array.prototype.slice.call(form.querySelectorAll('[data-item]'));
  var nominalDiubah = false;

  function angka(v) { return parseInt(String(v).replace(/\D/g, ''), 10) || 0; }

  rows.forEach(function (row) {
    var biaya = row.querySelector('[data-f="biaya"]');
    biaya.addEventListener('input', function () {
      biaya.dataset.manual = biaya.value.trim() ? '1' : '';
      var d = biaya.value.replace(/\D/g, '');
      biaya.value = d ? Number(d).toLocaleString('id-ID') : '';
      hitung();
    });
    row.querySelectorAll('[data-inc],[data-dec]').forEach(function (b) {
      b.addEventListener('click', function () {
        var f = b.dataset.inc || b.dataset.dec;
        var inp = row.querySelector('[data-f="' + f + '"]');
        inp.value = angka(inp.value) + (b.dataset.inc ? 1 : -1);
        hitung();
      });
    });
    row.querySelectorAll('[data-f="kembali"],[data-f="rusak"]').forEach(function (i) { i.addEventListener('input', hitung); });
  });

  var semua = form.querySelector('[data-semua-baik]');
  semua.addEventListener('click', function () {
    rows.forEach(function (r) { r.querySelector('[data-f="kembali"]').value = r.dataset.disewa; r.querySelector('[data-f="rusak"]').value = 0; });
    hitung();
  });
  var nominal = form.querySelector('[data-nominal]');
  if (nominal) nominal.addEventListener('input', function () { nominalDiubah = true; });

  form.querySelectorAll('input[name="pembayaran"]').forEach(function (r) {
    r.addEventListener('change', function () {
      form.querySelector('[data-nominal-wrap]').hidden = form.querySelector('input[name="pembayaran"]:checked').value !== 'TUNAI';
    });
  });

  function hitung() {
    var t = { baik: 0, rusak: 0, hilang: 0, biaya: 0 };
    var sesuai = true;
    rows.forEach(function (row) {
      var disewa = +row.dataset.disewa, harga = +row.dataset.harga;
      var kIn = row.querySelector('[data-f="kembali"]'), rIn = row.querySelector('[data-f="rusak"]');
      var kembali = Math.max(0, Math.min(disewa, angka(kIn.value)));
      var rusak = Math.max(0, Math.min(kembali, angka(rIn.value)));
      kIn.value = kembali; rIn.value = rusak;
      var hilang = disewa - kembali, baik = kembali - rusak;
      row.querySelector('[data-o="baik"]').textContent = baik;
      row.querySelector('[data-o="hilang"]').textContent = hilang;
      if (hilang > 0) sesuai = false;
      var masalah = rusak + hilang > 0;
      row.classList.toggle('masalah', masalah);
      var wrap = row.querySelector('[data-biaya-wrap]');
      wrap.hidden = !masalah;
      var bIn = row.querySelector('[data-f="biaya"]');
      var def = harga * (rusak * tarif.rusak + hilang * tarif.hilang);
      if (!bIn.dataset.manual) { bIn.value = masalah ? def.toLocaleString('id-ID') : ''; }
      bIn.placeholder = 'default ' + def.toLocaleString('id-ID');
      t.baik += baik; t.rusak += rusak; t.hilang += hilang;
      t.biaya += masalah ? (bIn.dataset.manual ? angka(bIn.value) : def) : 0;
    });

    ['baik', 'rusak', 'hilang'].forEach(function (k) { form.querySelector('[data-t="' + k + '"]').textContent = t[k]; });
    form.querySelector('[data-t="biaya"]').textContent = rp(t.biaya);
    form.querySelector('[data-d1-teks]').textContent = sesuai ? '[Sesuai] → M1' : '[Tidak Sesuai] → R1 catat kekurangan';
    form.querySelector('[data-d1]').classList.toggle('alert-d', !sesuai);
    form.querySelector('[data-selisih]').hidden = sesuai;
    var ada = t.rusak + t.hilang > 0;
    form.querySelector('[data-d2-teks]').textContent = ada ? '[Ada Kerusakan / Kehilangan] → A5 hitung biaya' : '[Tidak Ada] → M2';
    form.querySelector('[data-d2]').classList.toggle('alert-d', ada);
    form.querySelector('[data-bayar]').hidden = !(t.biaya > 0);
    if (nominal && !nominalDiubah) nominal.value = t.biaya ? t.biaya.toLocaleString('id-ID') : '';

    var btn = document.querySelector('[data-diagram-open]');
    if (btn) btn.dataset.highlight = sesuai ? (ada ? 'A4,D2,A5,A6,D3' : 'A4,D2,M2,D4') : 'D1,R1,M1';
  }
  hitung();
})();
