/* Halaman /alur — tab 5 diagram, ringkasan & tabel komponen otomatis. */
(function () {
  'use strict';
  var dataEl = document.getElementById('alur-data');
  if (!dataEl || !window.DrawioViewer) return;

  var DV = window.DrawioViewer;
  var daftar = JSON.parse(dataEl.textContent);
  var models = {};
  var host = document.querySelector('[data-alur-host]');
  var tabs = document.querySelectorAll('[data-tabs] [data-slug]');
  var tabelBody = document.querySelector('[data-tabel-komponen]');
  var ringkasan = document.querySelector('[data-ringkasan] tbody');
  var judulTabel = document.querySelector('[data-judul-tabel]');
  var infoDiagram = document.querySelector('[data-info-diagram]');
  var aktif = null;

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  Promise.all(daftar.map(function (d) {
    return DV.load(d.url).then(function (m) { models[d.slug] = m; });
  })).then(function () {
    isiRingkasan();
    var awal = (location.hash || '').replace('#', '');
    pilih(models[awal] ? awal : daftar[0].slug);
  }).catch(function (err) {
    host.innerHTML = '<div class="dv-error">Gagal memuat diagram: ' + esc(err.message) + '</div>';
  });

  tabs.forEach(function (t) {
    t.addEventListener('click', function () { pilih(t.dataset.slug); });
  });

  function pilih(slug) {
    if (!models[slug]) return;
    aktif = slug;
    tabs.forEach(function (t) { t.setAttribute('aria-selected', t.dataset.slug === slug ? 'true' : 'false'); });
    var d = daftar.filter(function (x) { return x.slug === slug; })[0];
    var m = models[slug];
    DV.createViewer(host, m, { fit: 'lebar' });
    judulTabel.textContent = d.judul;
    var node = m.vertices.filter(function (v) { return ['action', 'decision', 'merge', 'initial', 'activityFinal', 'flowFinal', 'fork', 'join'].indexOf(v.kind) >= 0; }).length;
    infoDiagram.innerHTML = '<strong>' + esc(m.nama) + '</strong> · Aktor: ' + esc(d.aktor) +
      ' · Swimlane: ' + esc(m.lanes.map(function (l) { return l.nama; }).join(' | ')) +
      ' · ' + node + ' node, ' + m.edges.length + ' control flow · file <code>' + esc(d.file) + '</code>';
    isiTabel(m);
    ringkasan.querySelectorAll('tr').forEach(function (tr) { tr.classList.toggle('aktif', tr.dataset.slug === slug); });
    if (history.replaceState) history.replaceState(null, '', '#' + slug);
  }

  function isiTabel(m) {
    var st = DV.stats(m);
    tabelBody.innerHTML = st.map(function (r) {
      var contoh = r.contoh.length
        ? r.contoh.slice(0, 4).map(function (c) { return '<span>' + esc(c) + '</span>'; }).join('') + (r.contoh.length > 4 ? ' <em class="muted">+' + (r.contoh.length - 4) + ' lagi</em>' : '')
        : '<em class="muted">—</em>';
      return '<tr>' +
        '<td>' + DV.ikon(r.key) + '</td>' +
        '<td><strong>' + esc(r.nama) + '</strong></td>' +
        '<td class="jumlah' + (r.jumlah ? '' : ' nol') + '">' + r.jumlah + '</td>' +
        '<td class="small">' + esc(r.fungsi) + '</td>' +
        '<td class="contoh">' + contoh + '</td>' +
        '</tr>';
    }).join('');
  }

  function isiRingkasan() {
    var urut = ['initial', 'action', 'decision', 'merge', 'controlFlow', 'guard', 'swimlane', 'activityFinal', 'flowFinal', 'forkJoin'];
    var total = {};
    ringkasan.innerHTML = daftar.map(function (d, i) {
      var st = DV.stats(models[d.slug]);
      var per = {};
      st.forEach(function (r) { per[r.key] = r.jumlah; total[r.key] = (total[r.key] || 0) + r.jumlah; });
      return '<tr data-slug="' + esc(d.slug) + '"><td><strong>UC' + (i + 1) + '</strong> ' + esc(d.judul) + '</td>' +
        urut.map(function (k) { return '<td class="num' + (per[k] ? '' : ' muted') + '">' + per[k] + '</td>'; }).join('') + '</tr>';
    }).join('') +
      '<tr style="cursor:default"><td><strong>Total</strong></td>' + urut.map(function (k) { return '<td class="num"><strong>' + total[k] + '</strong></td>'; }).join('') + '</tr>';
    ringkasan.querySelectorAll('tr[data-slug]').forEach(function (tr) {
      tr.addEventListener('click', function () {
        pilih(tr.dataset.slug);
        document.querySelector('.alur-tabs').scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });
  }
})();
