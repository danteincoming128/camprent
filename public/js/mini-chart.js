/* Grafik SVG buatan sendiri (bar & line) — tanpa library chart. */
(function (global) {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';

  function el(tag, a, p) {
    var n = document.createElementNS(NS, tag);
    for (var k in a) n.setAttribute(k, a[k]);
    if (p) p.appendChild(n);
    return n;
  }

  function ringkas(n, format) {
    if (format === 'rupiah') {
      if (n >= 1e9) return (n / 1e9).toFixed(1).replace('.', ',') + ' M';
      if (n >= 1e6) return (n / 1e6).toFixed(1).replace('.', ',') + ' jt';
      if (n >= 1e3) return Math.round(n / 1e3) + ' rb';
      return String(n);
    }
    return String(Math.round(n));
  }
  function penuh(n, format) {
    return format === 'rupiah' ? 'Rp ' + Math.round(n).toLocaleString('id-ID') : Math.round(n).toLocaleString('id-ID');
  }

  function niceMax(v) {
    if (v <= 0) return 1;
    var p = Math.pow(10, Math.floor(Math.log10(v)));
    var f = v / p;
    return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * p;
  }

  function render(host, d) {
    host.innerHTML = '';
    var W = Math.max(280, host.clientWidth || 400), H = host.clientHeight || 210;
    var m = { l: 48, r: 10, t: 12, b: 26 };
    var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': d.judul }, host);
    var defs = el('defs', {}, svg);
    var gb = el('linearGradient', { id: 'gradBar', x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
    el('stop', { offset: '0', 'stop-color': '#818cf8' }, gb);
    el('stop', { offset: '1', 'stop-color': '#4338ca' }, gb);
    var ga = el('linearGradient', { id: 'gradArea', x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
    el('stop', { offset: '0', 'stop-color': 'rgba(129,140,248,.45)' }, ga);
    el('stop', { offset: '1', 'stop-color': 'rgba(129,140,248,0)' }, ga);

    var vals = d.values.map(Number);
    var n = vals.length;
    var max = niceMax(Math.max.apply(null, vals.concat([0])));
    var iw = W - m.l - m.r, ih = H - m.t - m.b;
    var x = function (i) { return m.l + (n <= 1 ? iw / 2 : (i + 0.5) * iw / n); };
    var y = function (v) { return m.t + ih - (v / max) * ih; };

    for (var g = 0; g <= 4; g++) {
      var gv = max * g / 4, gy = y(gv);
      el('line', { x1: m.l, x2: W - m.r, y1: gy, y2: gy, class: g ? 'grid' : 'ax' }, svg);
      el('text', { x: m.l - 6, y: gy + 3, 'text-anchor': 'end', class: 'lbl' }, svg).textContent = ringkas(gv, d.format);
    }
    var langkah = Math.ceil(n / Math.max(1, Math.floor(iw / 46)));
    d.labels.forEach(function (lb, i) {
      if (i % langkah) return;
      el('text', { x: x(i), y: H - 8, 'text-anchor': 'middle', class: 'lbl' }, svg).textContent = lb;
    });

    var tip = document.createElement('div');
    tip.className = 'chart-tip';
    tip.hidden = true;
    host.appendChild(tip);
    function tunjuk(i, px, py) {
      tip.hidden = false;
      tip.textContent = d.labels[i] + ' · ' + penuh(vals[i], d.format);
      tip.style.left = (px / W * 100) + '%';
      tip.style.top = (py / H * 100) + '%';
    }
    svg.addEventListener('mouseleave', function () { tip.hidden = true; });

    if (d.tipe === 'bar') {
      var bw = Math.max(2, Math.min(28, iw / n * 0.7));
      vals.forEach(function (v, i) {
        var r = el('rect', { x: x(i) - bw / 2, y: y(v), width: bw, height: Math.max(0, m.t + ih - y(v)), rx: Math.min(4, bw / 3), class: 'bar' }, svg);
        r.addEventListener('mouseenter', function () { tunjuk(i, x(i), y(v)); });
      });
    } else {
      var pts = vals.map(function (v, i) { return [x(i), y(v)]; });
      if (pts.length) {
        el('path', { d: 'M' + pts[0][0] + ',' + (m.t + ih) + ' L' + pts.map(function (p) { return p.join(','); }).join(' L') + ' L' + pts[pts.length - 1][0] + ',' + (m.t + ih) + ' Z', class: 'area' }, svg);
        el('path', { d: 'M' + pts.map(function (p) { return p.join(','); }).join(' L'), class: 'line' }, svg);
        pts.forEach(function (p, i) {
          var c = el('circle', { cx: p[0], cy: p[1], r: n > 40 ? 2 : 3.5, class: 'dot' }, svg);
          var hit = el('rect', { x: p[0] - iw / n / 2, y: m.t, width: iw / n, height: ih, fill: 'transparent' }, svg);
          hit.addEventListener('mouseenter', function () { tunjuk(i, p[0], p[1]); c.setAttribute('r', 5); });
          hit.addEventListener('mouseleave', function () { c.setAttribute('r', n > 40 ? 2 : 3.5); });
        });
      }
    }
  }

  function semua(root) {
    (root || document).querySelectorAll('[data-chart]').forEach(function (h) {
      var d = JSON.parse(h.dataset.chart);
      render(h, d);
      h._chart = d;
    });
  }
  var t;
  global.addEventListener('resize', function () {
    clearTimeout(t);
    t = setTimeout(function () { document.querySelectorAll('[data-chart]').forEach(function (h) { if (h._chart) render(h, h._chart); }); }, 150);
  });
  global.MiniChart = { render: render, semua: semua };
  document.addEventListener('DOMContentLoaded', function () { semua(); });
  if (document.readyState !== 'loading') semua();
})(window);
