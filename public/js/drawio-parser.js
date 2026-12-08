/*!
 * CampRent — parser & renderer file .drawio buatan sendiri (tanpa library eksternal).
 *
 *  DrawioViewer.load(url)            -> Promise<model>   (ambil XML lalu parse)
 *  DrawioViewer.parse(xmlText)       -> Promise<model>   (mendukung diagram terkompresi)
 *  DrawioViewer.stats(model)         -> jumlah komponen activity diagram
 *  DrawioViewer.createViewer(el, model, opsi) -> viewer (zoom/pan/fit, highlight, "Putar Alur")
 *
 * Komponen yang dikenali: Initial Node, Action, Decision, Merge, Control Flow,
 * Guard Condition, Swimlane, Activity Final, Flow Final, Fork & Join.
 */
(function (global) {
  'use strict';

  var SVGNS = 'http://www.w3.org/2000/svg';

  /* ------------------------------------------------------------------ util */

  function parseStyle(str) {
    var o = {};
    String(str || '').split(';').forEach(function (part) {
      if (!part) return;
      var i = part.indexOf('=');
      if (i < 0) o[part.trim()] = true;
      else o[part.slice(0, i).trim()] = part.slice(i + 1).trim();
    });
    return o;
  }

  function num(v, d) {
    var n = parseFloat(v);
    return isFinite(n) ? n : (d === undefined ? 0 : d);
  }

  function decodeEntities(s) {
    return s
      .replace(/&nbsp;/g, ' ')
      .replace(/&lt;/g, '<')
      .replace(/&gt;/g, '>')
      .replace(/&quot;/g, '"')
      .replace(/&#39;/g, "'")
      .replace(/&#(\d+);/g, function (_, n) { return String.fromCharCode(+n); })
      .replace(/&amp;/g, '&');
  }

  /** Label draw.io bisa berisi HTML (html=1). Ubah ke teks biasa dengan baris baru. */
  function htmlToText(v) {
    if (!v) return '';
    var s = String(v)
      .replace(/<br\s*\/?>/gi, '\n')
      .replace(/<\/(div|p|li)>/gi, '\n')
      .replace(/<[^>]+>/g, '');
    return decodeEntities(s).replace(/[ \t]+/g, ' ').replace(/\n\s*\n+/g, '\n').trim();
  }

  function childrenByTag(el, tag) {
    var out = [];
    for (var i = 0; i < el.childNodes.length; i++) {
      var c = el.childNodes[i];
      if (c.nodeType === 1 && c.nodeName === tag) out.push(c);
    }
    return out;
  }

  function approx(a, b) { return Math.abs(a - b) < 0.5; }

  /* ------------------------------------------------------------------ parse */

  function base64ToBytes(b64) {
    var bin = global.atob(b64.replace(/\s+/g, ''));
    var bytes = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    return bytes;
  }

  /** Diagram terkompresi: base64 -> deflate mentah -> XML ter-URI-encode. */
  function inflateDiagram(text) {
    if (typeof global.DecompressionStream === 'undefined') {
      return Promise.reject(new Error('Diagram terkompresi butuh browser yang mendukung DecompressionStream.'));
    }
    var stream = new Blob([base64ToBytes(text)]).stream().pipeThrough(new global.DecompressionStream('deflate-raw'));
    return new Response(stream).text().then(function (s) { return decodeURIComponent(s); });
  }

  function parse(xmlText, opsi) {
    opsi = opsi || {};
    var DP = opsi.DOMParser || global.DOMParser;
    var doc = new DP().parseFromString(xmlText, 'text/xml');
    if (doc.getElementsByTagName('parsererror').length) {
      return Promise.reject(new Error('XML diagram tidak valid.'));
    }
    var diagramEl = doc.getElementsByTagName('diagram')[0];
    var nama = diagramEl ? diagramEl.getAttribute('name') : (opsi.nama || 'Diagram');
    var modelEl = doc.getElementsByTagName('mxGraphModel')[0];

    if (modelEl) return Promise.resolve(buildModel(modelEl, nama));
    if (diagramEl && diagramEl.textContent.trim()) {
      return inflateDiagram(diagramEl.textContent).then(function (inner) {
        var d2 = new DP().parseFromString(inner, 'text/xml');
        var m2 = d2.getElementsByTagName('mxGraphModel')[0];
        if (!m2) throw new Error('mxGraphModel tidak ditemukan.');
        return buildModel(m2, nama);
      });
    }
    return Promise.reject(new Error('mxGraphModel tidak ditemukan.'));
  }

  function load(url, opsi) {
    return fetch(url, { headers: { Accept: 'application/xml' }, credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok) throw new Error('Gagal memuat diagram (' + r.status + ').');
        return r.text();
      })
      .then(function (xml) { return parse(xml, opsi); });
  }

  function readCell(c) {
    // Sel dengan properti tambahan dibungkus <object>/<UserObject label="..">.
    var wrapper = c.parentNode && (c.parentNode.nodeName === 'object' || c.parentNode.nodeName === 'UserObject') ? c.parentNode : null;
    var id = (wrapper && wrapper.getAttribute('id')) || c.getAttribute('id');
    var raw = wrapper ? (wrapper.getAttribute('label') || '') : (c.getAttribute('value') || '');
    var geo = childrenByTag(c, 'mxGeometry')[0] || null;
    return {
      id: id,
      parent: c.getAttribute('parent'),
      value: htmlToText(raw),
      style: parseStyle(c.getAttribute('style')),
      vertex: c.getAttribute('vertex') === '1',
      edge: c.getAttribute('edge') === '1',
      source: c.getAttribute('source'),
      target: c.getAttribute('target'),
      geo: geo
    };
  }

  function buildModel(modelEl, nama) {
    var cellEls = modelEl.getElementsByTagName('mxCell');
    var byId = {};
    var vertices = [];
    var edges = [];

    for (var i = 0; i < cellEls.length; i++) {
      var c = readCell(cellEls[i]);
      byId[c.id] = c;
      var g = c.geo;
      if (c.vertex) {
        c.x = num(g && g.getAttribute('x'));
        c.y = num(g && g.getAttribute('y'));
        c.w = num(g && g.getAttribute('width'));
        c.h = num(g && g.getAttribute('height'));
        vertices.push(c);
      } else if (c.edge) {
        c.points = [];
        c.labelPos = { x: num(g && g.getAttribute('x')), y: num(g && g.getAttribute('y')) };
        c.labelOffset = { x: 0, y: 0 };
        if (g) {
          childrenByTag(g, 'Array').forEach(function (arr) {
            if (arr.getAttribute('as') !== 'points') return;
            childrenByTag(arr, 'mxPoint').forEach(function (p) {
              c.points.push({ x: num(p.getAttribute('x')), y: num(p.getAttribute('y')) });
            });
          });
          childrenByTag(g, 'mxPoint').forEach(function (p) {
            var as = p.getAttribute('as');
            var pt = { x: num(p.getAttribute('x')), y: num(p.getAttribute('y')) };
            if (as === 'sourcePoint') c.sourcePoint = pt;
            else if (as === 'targetPoint') c.targetPoint = pt;
            else if (as === 'offset') c.labelOffset = pt;
          });
        }
        edges.push(c);
      }
    }

    // Posisi absolut (vertex di dalam container/grup memakai koordinat relatif terhadap induknya).
    vertices.forEach(function (v) {
      var p = byId[v.parent];
      var guard = 0;
      while (p && p.vertex && guard++ < 20) {
        v.x += p.x;
        v.y += p.y;
        p = byId[p.parent];
      }
    });

    var model = {
      nama: nama,
      background: modelEl.getAttribute('background') || '#ffffff',
      byId: byId,
      vertices: vertices,
      edges: edges.filter(function (e) { return byId[e.source] && byId[e.target]; }),
      lanes: [],
      outgoing: {},
      incoming: {}
    };

    model.edges.forEach(function (e) {
      (model.outgoing[e.source] = model.outgoing[e.source] || []).push(e);
      (model.incoming[e.target] = model.incoming[e.target] || []).push(e);
      e.guard = /^\s*\[.*\]\s*$/.test(e.value) ? e.value.trim() : null;
    });

    classify(model);
    buildLanes(model);
    model.bounds = computeBounds(model);
    return model;
  }

  /* ------------------------------------------------------------------ klasifikasi */

  function classify(model) {
    model.vertices.forEach(function (v) {
      var s = v.style;
      var out = (model.outgoing[v.id] || []).length;
      var inc = (model.incoming[v.id] || []).length;
      var kecil = v.w <= 60 && v.h <= 60;

      if (s.text) v.kind = 'text';
      else if (s.swimlane || s.shape === 'swimlane') v.kind = 'swimlane';
      else if (s.shape === 'endState') v.kind = 'activityFinal';
      else if (s.shape === 'sumEllipse' || s.shape === 'flowFinal' || s.shape === 'mxgraph.flowchart.or') v.kind = 'flowFinal';
      else if ((s.ellipse || s.shape === 'ellipse') && kecil) v.kind = 'initial';
      else if (s.rhombus || s.shape === 'rhombus') v.kind = out >= 2 ? 'decision' : (inc >= 2 ? 'merge' : (v.value ? 'decision' : 'merge'));
      else if (s.shape === 'line' || s.shape === 'mxgraph.flowchart.parallel_mode' ||
        (!v.value && (v.w <= 12 || v.h <= 12) && (v.w >= 30 || v.h >= 30) && s.fillColor && s.fillColor !== 'none')) {
        v.kind = out >= 2 ? 'fork' : 'join';
      }
      else if (String(s.rounded) === '1' || s.shape === 'mxgraph.flowchart.terminator') v.kind = 'action';
      else if (v.value && v.h <= 60 && !(model.incoming[v.id] || model.outgoing[v.id])) v.kind = 'laneHeader';
      else if (!v.value && v.h >= 200 && !(model.incoming[v.id] || model.outgoing[v.id])) v.kind = 'laneBody';
      else v.kind = (model.incoming[v.id] || model.outgoing[v.id]) ? 'action' : 'shape';
    });
  }

  function buildLanes(model) {
    var headers = model.vertices.filter(function (v) { return v.kind === 'laneHeader'; });
    var bodies = model.vertices.filter(function (v) { return v.kind === 'laneBody'; });
    headers.forEach(function (h) {
      var body = bodies.filter(function (b) { return approx(b.x, h.x) && approx(b.w, h.w); })[0];
      model.lanes.push({
        id: h.id,
        nama: h.value,
        x: h.x, y: h.y, w: h.w,
        h: body ? (body.y + body.h - h.y) : h.h,
        header: h, body: body || null
      });
    });
    model.vertices.filter(function (v) { return v.kind === 'swimlane'; }).forEach(function (s) {
      model.lanes.push({ id: s.id, nama: s.value, x: s.x, y: s.y, w: s.w, h: s.h, header: s, body: null, native: true });
    });
    model.lanes.sort(function (a, b) { return a.x - b.x; });
    model.vertices.forEach(function (v) {
      var cx = v.x + v.w / 2;
      var lane = model.lanes.filter(function (l) { return cx >= l.x && cx <= l.x + l.w; })[0];
      v.lane = lane ? lane.nama : null;
    });
  }

  function computeBounds(model) {
    var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    model.vertices.forEach(function (v) {
      minX = Math.min(minX, v.x); minY = Math.min(minY, v.y);
      maxX = Math.max(maxX, v.x + v.w); maxY = Math.max(maxY, v.y + v.h);
    });
    model.edges.forEach(function (e) {
      e.points.forEach(function (p) {
        minX = Math.min(minX, p.x); minY = Math.min(minY, p.y);
        maxX = Math.max(maxX, p.x); maxY = Math.max(maxY, p.y);
      });
    });
    if (!isFinite(minX)) return { x: 0, y: 0, w: 100, h: 100 };
    return { x: minX, y: minY, w: maxX - minX, h: maxY - minY };
  }

  /* ------------------------------------------------------------------ statistik komponen */

  var KOMPONEN = [
    { key: 'initial', nama: 'Initial Node', fungsi: 'Titik awal aktivitas; menandai alur mulai dijalankan.' },
    { key: 'action', nama: 'Action', fungsi: 'Langkah/aktivitas yang dikerjakan aktor atau sistem.' },
    { key: 'decision', nama: 'Decision', fungsi: 'Percabangan berdasarkan kondisi: satu alur masuk, beberapa keluar dengan guard.' },
    { key: 'merge', nama: 'Merge', fungsi: 'Menyatukan kembali beberapa alur alternatif menjadi satu alur.' },
    { key: 'controlFlow', nama: 'Control Flow', fungsi: 'Panah yang menunjukkan urutan perpindahan antar-node.' },
    { key: 'guard', nama: 'Guard Condition', fungsi: 'Syarat dalam [kurung siku] yang harus benar agar cabang dilalui.' },
    { key: 'swimlane', nama: 'Swimlane', fungsi: 'Partisi yang menunjukkan aktor/pihak penanggung jawab aktivitas.' },
    { key: 'activityFinal', nama: 'Activity Final', fungsi: 'Akhir dari seluruh aktivitas.' },
    { key: 'flowFinal', nama: 'Flow Final', fungsi: 'Mengakhiri satu alur saja tanpa menghentikan alur lain.' },
    { key: 'forkJoin', nama: 'Fork & Join', fungsi: 'Fork memecah alur menjadi paralel; Join menyatukan alur paralel.' }
  ];

  function potong(s, n) {
    s = String(s || '').replace(/\s+/g, ' ').trim();
    return s.length > n ? s.slice(0, n - 1) + '…' : s;
  }

  function stats(model) {
    var by = function (k) { return model.vertices.filter(function (v) { return v.kind === k; }); };
    var label = function (id) { var v = model.byId[id]; return v ? (v.value || v.id) : id; };
    var keluar = function (v) { return model.outgoing[v.id] || []; };
    var masuk = function (v) { return model.incoming[v.id] || []; };

    var initial = by('initial');
    var action = by('action');
    var decision = by('decision');
    var merge = by('merge');
    var af = by('activityFinal');
    var ff = by('flowFinal');
    var fj = by('fork').concat(by('join'));
    var guards = model.edges.filter(function (e) { return e.guard; });

    var data = {
      initial: { jumlah: initial.length, contoh: initial.map(function (v) {
        // Lewati merge di awal agar contoh menyebut aksi pertama.
        var e = keluar(v)[0];
        var t = e ? model.byId[e.target] : null;
        if (t && t.kind === 'merge' && keluar(t)[0]) t = model.byId[keluar(t)[0].target];
        return 'Mulai di lajur ' + (v.lane || '-') + (t ? ' → "' + potong(t.value, 40) + '"' : '');
      }) },
      action: { jumlah: action.length, contoh: action.slice(0, 3).map(function (v) { return v.id + ': ' + potong(v.value, 46); }) },
      decision: { jumlah: decision.length, contoh: decision.map(function (v) { return v.id + ': ' + potong(v.value, 48); }) },
      merge: { jumlah: merge.length, contoh: merge.map(function (v) {
        var e = keluar(v)[0];
        return v.id + ' (' + masuk(v).length + ' masuk → "' + potong(e ? label(e.target) : '-', 32) + '")';
      }) },
      controlFlow: { jumlah: model.edges.length, contoh: model.edges.slice(0, 2).map(function (e) { return e.source + ' → ' + e.target; }) },
      guard: { jumlah: guards.length, contoh: guards.map(function (e) { return e.guard; }) },
      swimlane: { jumlah: model.lanes.length, contoh: model.lanes.map(function (l) { return l.nama; }) },
      activityFinal: { jumlah: af.length, contoh: af.map(function (v) {
        var e = masuk(v)[0];
        return 'Setelah "' + potong(e ? label(e.source) : '-', 44) + '"';
      }) },
      flowFinal: { jumlah: ff.length, contoh: ff.map(function (v) {
        var e = masuk(v)[0];
        return (e && e.guard ? e.guard + ' dari "' + potong(label(e.source), 30) + '"' : 'Flow final');
      }) },
      forkJoin: { jumlah: fj.length, contoh: fj.length ? fj.map(function (v) { return v.kind + ' ' + v.id; }) : ['Tidak dipakai pada diagram ini'] }
    };

    return KOMPONEN.map(function (k) {
      return { key: k.key, nama: k.nama, fungsi: k.fungsi, jumlah: data[k.key].jumlah, contoh: data[k.key].contoh };
    });
  }

  /* ------------------------------------------------------------------ geometri edge */

  function center(v) { return { x: v.x + v.w / 2, y: v.y + v.h / 2 }; }

  function sideOf(fx, fy) {
    if (fx <= 0.001) return 'W';
    if (fx >= 0.999) return 'E';
    if (fy <= 0.001) return 'N';
    if (fy >= 0.999) return 'S';
    return null;
  }

  function sisiOtomatis(a, b) {
    var ca = center(a), cb = center(b);
    var dx = cb.x - ca.x, dy = cb.y - ca.y;
    if (Math.abs(dy) >= Math.abs(dx)) return dy >= 0 ? ['S', 'N'] : ['N', 'S'];
    return dx >= 0 ? ['E', 'W'] : ['W', 'E'];
  }

  var FRAKSI = { N: [0.5, 0], S: [0.5, 1], E: [1, 0.5], W: [0, 0.5] };

  function titikSisi(v, fx, fy) { return { x: v.x + v.w * fx, y: v.y + v.h * fy }; }

  function axis(side) { return side === 'N' || side === 'S' ? 'V' : 'H'; }

  /** Rute ortogonal sederhana (setara orthogonalEdgeStyle untuk kasus diagram aktivitas). */
  function route(model, e) {
    var s = model.byId[e.source], t = model.byId[e.target];
    var st = e.style;
    var auto = sisiOtomatis(s, t);

    var sx = st.exitX !== undefined ? num(st.exitX) : null, sy = st.exitY !== undefined ? num(st.exitY) : null;
    var tx = st.entryX !== undefined ? num(st.entryX) : null, ty = st.entryY !== undefined ? num(st.entryY) : null;

    var sSide = sx !== null && sy !== null ? sideOf(sx, sy) : (e.points.length ? null : auto[0]);
    var tSide = tx !== null && ty !== null ? sideOf(tx, ty) : (e.points.length ? null : auto[1]);

    var start = sx !== null && sy !== null ? titikSisi(s, sx, sy)
      : (sSide ? titikSisi(s, FRAKSI[sSide][0], FRAKSI[sSide][1]) : center(s));
    var end = tx !== null && ty !== null ? titikSisi(t, tx, ty)
      : (tSide ? titikSisi(t, FRAKSI[tSide][0], FRAKSI[tSide][1]) : center(t));

    // Tanpa sisi eksplisit tetapi ada waypoint: pilih sisi yang menghadap waypoint pertama/terakhir.
    if (!sSide && e.points.length) {
      var p0 = e.points[0], cs = center(s);
      sSide = Math.abs(p0.x - cs.x) > Math.abs(p0.y - cs.y) ? (p0.x > cs.x ? 'E' : 'W') : (p0.y > cs.y ? 'S' : 'N');
      start = titikSisi(s, FRAKSI[sSide][0], FRAKSI[sSide][1]);
    }
    if (!tSide && e.points.length) {
      var pn = e.points[e.points.length - 1], ct = center(t);
      tSide = Math.abs(pn.x - ct.x) > Math.abs(pn.y - ct.y) ? (pn.x > ct.x ? 'E' : 'W') : (pn.y > ct.y ? 'S' : 'N');
      end = titikSisi(t, FRAKSI[tSide][0], FRAKSI[tSide][1]);
    }

    var pts = [start].concat(e.points, [end]);
    var out = [start];
    var dir = sSide ? axis(sSide) : null;

    for (var i = 1; i < pts.length; i++) {
      var a = out[out.length - 1], b = pts[i];
      var terakhir = i === pts.length - 1;
      var perlu = terakhir && tSide ? axis(tSide) : null;

      if (approx(a.x, b.x) || approx(a.y, b.y)) {
        out.push(b);
        dir = approx(a.x, b.x) ? 'V' : 'H';
        continue;
      }
      if (perlu && dir === perlu) {
        if (perlu === 'V') { var my = (a.y + b.y) / 2; out.push({ x: a.x, y: my }, { x: b.x, y: my }); }
        else { var mx = (a.x + b.x) / 2; out.push({ x: mx, y: a.y }, { x: mx, y: b.y }); }
        out.push(b);
        dir = perlu;
        continue;
      }
      if (perlu) {
        out.push(perlu === 'V' ? { x: b.x, y: a.y } : { x: a.x, y: b.y });
        out.push(b);
        dir = perlu;
        continue;
      }
      if (dir === 'V') { out.push({ x: a.x, y: b.y }); dir = 'H'; }
      else { out.push({ x: b.x, y: a.y }); dir = 'V'; }
      out.push(b);
    }
    return sederhanakan(out);
  }

  function sederhanakan(pts) {
    var r = [];
    pts.forEach(function (p) {
      var last = r[r.length - 1];
      if (last && approx(last.x, p.x) && approx(last.y, p.y)) return;
      r.push(p);
    });
    for (var i = r.length - 2; i > 0; i--) {
      var a = r[i - 1], b = r[i], c = r[i + 1];
      if ((approx(a.x, b.x) && approx(b.x, c.x)) || (approx(a.y, b.y) && approx(b.y, c.y))) r.splice(i, 1);
    }
    return r;
  }

  function panjang(pts) {
    var L = 0;
    for (var i = 1; i < pts.length; i++) L += Math.hypot(pts[i].x - pts[i - 1].x, pts[i].y - pts[i - 1].y);
    return L;
  }

  function titikPada(pts, f) {
    var target = panjang(pts) * f, acc = 0;
    for (var i = 1; i < pts.length; i++) {
      var a = pts[i - 1], b = pts[i];
      var seg = Math.hypot(b.x - a.x, b.y - a.y);
      if (acc + seg >= target || i === pts.length - 1) {
        var t = seg ? (target - acc) / seg : 0;
        t = Math.max(0, Math.min(1, t));
        return { x: a.x + (b.x - a.x) * t, y: a.y + (b.y - a.y) * t, horizontal: approx(a.y, b.y) };
      }
      acc += seg;
    }
    return { x: pts[0].x, y: pts[0].y, horizontal: true };
  }

  /* ------------------------------------------------------------------ render */

  var ukurCtx = null;
  function lebarTeks(teks, font) {
    if (!ukurCtx) ukurCtx = document.createElement('canvas').getContext('2d');
    ukurCtx.font = font;
    return ukurCtx.measureText(teks).width;
  }

  function bungkus(teks, maks, font) {
    var hasil = [];
    String(teks).split('\n').forEach(function (baris) {
      var kata = baris.split(/\s+/).filter(Boolean);
      var cur = '';
      kata.forEach(function (k) {
        var coba = cur ? cur + ' ' + k : k;
        if (lebarTeks(coba, font) <= maks || !cur) cur = coba;
        else { hasil.push(cur); cur = k; }
      });
      if (cur) hasil.push(cur);
    });
    return hasil;
  }

  function el(tag, attrs, parent) {
    var n = document.createElementNS(SVGNS, tag);
    if (attrs) for (var k in attrs) if (attrs[k] !== null && attrs[k] !== undefined) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }

  function html(tag, cls, parent, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    if (parent) parent.appendChild(n);
    return n;
  }

  function warna(v, def) { return v && v !== 'none' && v !== 'default' ? v : def; }

  function teksTengah(g, v, maksLebar, cx, cy) {
    var s = v.style;
    var fs = num(s.fontSize, 12);
    var tebal = (num(s.fontStyle, 0) & 1) ? 'bold ' : '';
    var font = tebal + fs + 'px Helvetica, Arial, sans-serif';
    var baris = bungkus(v.value, maksLebar, font);
    var lh = fs * 1.2;
    var y0 = cy - ((baris.length - 1) * lh) / 2 + fs * 0.35;
    var t = el('text', {
      x: cx, y: y0, 'text-anchor': 'middle', 'font-size': fs,
      'font-weight': tebal ? 'bold' : 'normal', fill: warna(s.fontColor, '#000000'),
      'font-family': 'Helvetica, Arial, sans-serif'
    }, g);
    baris.forEach(function (b, i) { el('tspan', { x: cx, dy: i === 0 ? 0 : lh }, t).textContent = b; });
    return t;
  }

  function createViewer(host, model, opsi) {
    opsi = opsi || {};
    host.innerHTML = '';
    host.classList.add('dv');

    var bar = html('div', 'dv-toolbar', host);
    var stage = html('div', 'dv-stage', host);
    stage.style.background = model.background;

    var svg = el('svg', { class: 'dv-svg', role: 'img', 'aria-label': model.nama, preserveAspectRatio: 'xMidYMid meet' }, stage);
    var defs = el('defs', null, svg);

    var markers = {};
    function marker(color) {
      if (markers[color]) return markers[color];
      var id = 'dv-arrow-' + uid();
      var m = el('marker', { id: id, viewBox: '0 0 10 10', refX: '9', refY: '5', markerWidth: '12', markerHeight: '12', orient: 'auto-start-reverse', markerUnits: 'userSpaceOnUse' }, defs);
      el('path', { d: 'M0,0 L10,5 L0,10 z', fill: color }, m);
      markers[color] = 'url(#' + id + ')';
      return markers[color];
    }

    var root = el('g', { class: 'dv-root' }, svg);
    var gLane = el('g', { class: 'dv-lanes' }, root);
    var gEdge = el('g', { class: 'dv-edges' }, root);
    var gNode = el('g', { class: 'dv-nodes' }, root);
    var gLabel = el('g', { class: 'dv-labels' }, root);
    var gToken = el('g', { class: 'dv-token-layer' }, root);

    var nodeEls = {};
    var edgeEls = {};

    // Swimlane
    model.lanes.forEach(function (l) {
      var g = el('g', { class: 'dv-lane' }, gLane);
      var bs = l.body ? l.body.style : l.header.style;
      el('rect', { x: l.x, y: l.y, width: l.w, height: l.h, fill: warna(bs.fillColor, 'none'), stroke: warna(bs.strokeColor, '#888') }, g);
      var hs = l.header.style;
      var hh = l.native ? num(hs.startSize, 30) : l.header.h;
      el('rect', { x: l.x, y: l.y, width: l.w, height: hh, fill: warna(hs.fillColor, '#eeeeee'), stroke: warna(hs.strokeColor, '#888') }, g);
      teksTengah(g, l.header, l.w - 10, l.x + l.w / 2, l.y + hh / 2);
    });

    // Edge
    model.edges.forEach(function (e) {
      var pts = route(model, e);
      e.route = pts;
      var s = e.style;
      var stroke = warna(s.strokeColor, '#000000');
      var d = pts.map(function (p, i) { return (i ? 'L' : 'M') + p.x + ',' + p.y; }).join(' ');
      var g = el('g', { class: 'dv-edge', 'data-id': e.id }, gEdge);
      var path = el('path', {
        d: d, fill: 'none', stroke: stroke, 'stroke-width': num(s.strokeWidth, 1),
        'marker-end': s.endArrow === 'none' ? null : marker(stroke),
        'stroke-dasharray': s.dashed === '1' ? '6 4' : null
      }, g);
      edgeEls[e.id] = { g: g, path: path };

      if (e.value) {
        var f = (Math.max(-1, Math.min(1, e.labelPos.x)) + 1) / 2;
        var p = titikPada(pts, f);
        var lx = p.x + (p.horizontal ? 0 : e.labelPos.y) + e.labelOffset.x;
        var ly = p.y + (p.horizontal ? e.labelPos.y : 0) + e.labelOffset.y;
        var fs = num(s.fontSize, 11);
        var font = ((num(s.fontStyle, 0) & 1) ? 'bold ' : '') + fs + 'px Helvetica, Arial, sans-serif';
        var baris = bungkus(e.value, 220, font);
        var lebar = Math.max.apply(null, baris.map(function (b) { return lebarTeks(b, font); }));
        var tinggi = baris.length * fs * 1.2;
        var gl = el('g', { class: 'dv-edge-label' + (e.guard ? ' dv-guard' : ''), 'data-id': e.id }, gLabel);
        el('rect', { x: lx - lebar / 2 - 4, y: ly - tinggi / 2 - 2, width: lebar + 8, height: tinggi + 4, rx: 3, fill: warna(s.labelBackgroundColor, model.background) }, gl);
        teksTengah(gl, { value: e.value, style: s }, 220, lx, ly);
      }
    });

    // Vertex
    model.vertices.forEach(function (v) {
      if (v.kind === 'laneHeader' || v.kind === 'laneBody' || v.kind === 'swimlane') return;
      var s = v.style;
      var g = el('g', { class: 'dv-node dv-' + v.kind, 'data-id': v.id }, gNode);
      var fill = warna(s.fillColor, '#ffffff');
      var stroke = warna(s.strokeColor, '#000000');
      var sw = num(s.strokeWidth, 1);
      var cx = v.x + v.w / 2, cy = v.y + v.h / 2;

      switch (v.kind) {
        case 'text':
          teksTengah(g, v, v.w + 40, cx, cy);
          break;
        case 'initial':
          el('ellipse', { class: 'dv-shape', cx: cx, cy: cy, rx: v.w / 2, ry: v.h / 2, fill: fill, stroke: stroke, 'stroke-width': sw }, g);
          break;
        case 'activityFinal':
          el('ellipse', { class: 'dv-shape', cx: cx, cy: cy, rx: v.w / 2, ry: v.h / 2, fill: fill, stroke: stroke, 'stroke-width': sw }, g);
          el('ellipse', { cx: cx, cy: cy, rx: v.w / 2 - 6, ry: v.h / 2 - 6, fill: stroke }, g);
          break;
        case 'flowFinal':
          el('ellipse', { class: 'dv-shape', cx: cx, cy: cy, rx: v.w / 2, ry: v.h / 2, fill: fill, stroke: stroke, 'stroke-width': sw }, g);
          var k = (v.w / 2) * 0.7071;
          el('path', { d: 'M' + (cx - k) + ',' + (cy - k) + 'L' + (cx + k) + ',' + (cy + k) + 'M' + (cx + k) + ',' + (cy - k) + 'L' + (cx - k) + ',' + (cy + k), stroke: stroke, 'stroke-width': sw }, g);
          break;
        case 'decision':
        case 'merge':
          el('path', { class: 'dv-shape', d: 'M' + cx + ',' + v.y + 'L' + (v.x + v.w) + ',' + cy + 'L' + cx + ',' + (v.y + v.h) + 'L' + v.x + ',' + cy + 'Z', fill: fill, stroke: stroke, 'stroke-width': sw }, g);
          if (v.value) teksTengah(g, v, v.w * 0.62, cx, cy);
          break;
        case 'fork':
        case 'join':
          el('rect', { class: 'dv-shape', x: v.x, y: v.y, width: v.w, height: v.h, fill: warna(s.fillColor, '#000'), stroke: stroke }, g);
          break;
        default: {
          var arc = String(s.rounded) === '1' ? Math.min(v.w, v.h) * num(s.arcSize, 20) / 100 : 0;
          el('rect', { class: 'dv-shape', x: v.x, y: v.y, width: v.w, height: v.h, rx: arc, ry: arc, fill: fill, stroke: stroke, 'stroke-width': sw }, g);
          if (v.value) teksTengah(g, v, v.w - 14, cx, cy);
        }
      }
      if (v.kind !== 'text') {
        var title = document.createElementNS(SVGNS, 'title');
        title.textContent = '[' + v.id + '] ' + labelKind(v.kind) + (v.value ? ': ' + v.value.replace(/\n/g, ' ') : '');
        g.appendChild(title);
      }
      nodeEls[v.id] = g;
    });

    /* ---------- zoom & pan via viewBox */
    var pad = 30;
    var vb = { x: model.bounds.x - pad, y: model.bounds.y - pad, w: model.bounds.w + pad * 2, h: model.bounds.h + pad * 2 };
    function terapkanVB() { svg.setAttribute('viewBox', [vb.x, vb.y, vb.w, vb.h].join(' ')); }
    function skala() {
      var r = svg.getBoundingClientRect();
      return Math.max(vb.w / (r.width || 1), vb.h / (r.height || 1));
    }
    function fit() {
      vb = { x: model.bounds.x - pad, y: model.bounds.y - pad, w: model.bounds.w + pad * 2, h: model.bounds.h + pad * 2 };
      terapkanVB();
    }
    function fitLebar() {
      var r = svg.getBoundingClientRect();
      var w = model.bounds.w + pad * 2;
      var h = w * (r.height / (r.width || 1));
      vb = { x: model.bounds.x - pad, y: model.bounds.y - pad, w: w, h: h };
      terapkanVB();
    }
    function zoom(faktor, px, py) {
      var r = svg.getBoundingClientRect();
      var sk = skala();
      // titik layar -> koordinat diagram (memperhitungkan letterbox "meet")
      var offX = (r.width - vb.w / sk) / 2, offY = (r.height - vb.h / sk) / 2;
      var gx = px === undefined ? vb.x + vb.w / 2 : vb.x + (px - r.left - offX) * sk;
      var gy = py === undefined ? vb.y + vb.h / 2 : vb.y + (py - r.top - offY) * sk;
      var nw = Math.max(120, Math.min(model.bounds.w * 6 + 400, vb.w / faktor));
      var f = nw / vb.w;
      vb = { x: gx - (gx - vb.x) * f, y: gy - (gy - vb.y) * f, w: vb.w * f, h: vb.h * f };
      terapkanVB();
    }
    function fokus(ids, minW) {
      var vs = (ids || []).map(function (id) { return model.byId[id]; }).filter(function (v) { return v && v.vertex; });
      if (!vs.length) return fit();
      var x1 = Math.min.apply(null, vs.map(function (v) { return v.x; }));
      var y1 = Math.min.apply(null, vs.map(function (v) { return v.y; }));
      var x2 = Math.max.apply(null, vs.map(function (v) { return v.x + v.w; }));
      var y2 = Math.max.apply(null, vs.map(function (v) { return v.y + v.h; }));
      var r = svg.getBoundingClientRect();
      var w = Math.max(x2 - x1 + 260, minW || 760);
      var h = Math.max(y2 - y1 + 200, w * (r.height / (r.width || 1)));
      w = Math.max(w, h * (r.width / (r.height || 1)));
      vb = { x: (x1 + x2) / 2 - w / 2, y: (y1 + y2) / 2 - h / 2, w: w, h: h };
      terapkanVB();
    }
    function pastikanTerlihat(id) {
      var v = model.byId[id];
      if (!v || !v.vertex) return;
      var m = 40;
      if (v.x < vb.x + m || v.x + v.w > vb.x + vb.w - m || v.y < vb.y + m || v.y + v.h > vb.y + vb.h - m) {
        vb.x = v.x + v.w / 2 - vb.w / 2;
        vb.y = v.y + v.h / 2 - vb.h / 2;
        terapkanVB();
      }
    }

    var pointers = {};
    var jarakAwal = 0;
    stage.addEventListener('pointerdown', function (ev) {
      if (ev.target.closest && ev.target.closest('.dv-choice, .dv-log')) return;
      pointers[ev.pointerId] = { x: ev.clientX, y: ev.clientY };
      stage.setPointerCapture(ev.pointerId);
      stage.classList.add('dragging');
      var ids = Object.keys(pointers);
      if (ids.length === 2) jarakAwal = Math.hypot(pointers[ids[0]].x - pointers[ids[1]].x, pointers[ids[0]].y - pointers[ids[1]].y);
    });
    stage.addEventListener('pointermove', function (ev) {
      var p = pointers[ev.pointerId];
      if (!p) return;
      var ids = Object.keys(pointers);
      if (ids.length === 2) {
        pointers[ev.pointerId] = { x: ev.clientX, y: ev.clientY };
        var a = pointers[ids[0]], b = pointers[ids[1]];
        var jarak = Math.hypot(a.x - b.x, a.y - b.y);
        if (jarakAwal) zoom(jarak / jarakAwal, (a.x + b.x) / 2, (a.y + b.y) / 2);
        jarakAwal = jarak;
        return;
      }
      var sk = skala();
      vb.x -= (ev.clientX - p.x) * sk;
      vb.y -= (ev.clientY - p.y) * sk;
      pointers[ev.pointerId] = { x: ev.clientX, y: ev.clientY };
      terapkanVB();
    });
    function lepas(ev) {
      delete pointers[ev.pointerId];
      if (!Object.keys(pointers).length) stage.classList.remove('dragging');
      jarakAwal = 0;
    }
    stage.addEventListener('pointerup', lepas);
    stage.addEventListener('pointercancel', lepas);
    stage.addEventListener('wheel', function (ev) {
      ev.preventDefault();
      zoom(Math.pow(1.0018, -ev.deltaY), ev.clientX, ev.clientY);
    }, { passive: false });

    /* ---------- toolbar */
    function tombol(teks, judul, fn, cls) {
      var b = html('button', 'dv-btn' + (cls ? ' ' + cls : ''), bar, teks);
      b.type = 'button';
      b.title = judul;
      b.addEventListener('click', fn);
      return b;
    }
    tombol('−', 'Perkecil', function () { zoom(1 / 1.25); });
    tombol('+', 'Perbesar', function () { zoom(1.25); });
    tombol('Fit', 'Tampilkan seluruh diagram', fit);
    tombol('↔', 'Sesuaikan lebar', fitLebar);
    var btnFokus = tombol('◎ Posisi', 'Fokus ke node yang disorot', function () { fokus(sorotan); });
    var info = html('span', 'dv-info', bar, model.nama);

    /* ---------- highlight */
    var sorotan = [];
    function highlight(ids, fokuskan) {
      sorotan = (ids || []).filter(function (id) { return nodeEls[id]; });
      Object.keys(nodeEls).forEach(function (id) { nodeEls[id].classList.toggle('dv-active', sorotan.indexOf(id) >= 0); });
      Object.keys(edgeEls).forEach(function (id) { edgeEls[id].g.classList.remove('dv-active'); });
      model.edges.forEach(function (e) {
        if (sorotan.indexOf(e.source) >= 0 && sorotan.indexOf(e.target) >= 0) edgeEls[e.id].g.classList.add('dv-active');
      });
      btnFokus.style.display = sorotan.length ? '' : 'none';
      if (fokuskan && sorotan.length) fokus(sorotan);
    }

    /* ---------- pemutar alur */
    var player = opsi.player === false ? null : buatPlayer();

    function buatPlayer() {
      var mode = html('select', 'dv-select', bar);
      mode.title = 'Mode Putar Alur';
      [['optimistic', 'Jalur optimistic'], ['pessimistic', 'Jalur pessimistic'], ['manual', 'Pilih cabang manual']].forEach(function (m) {
        var o = html('option', null, mode, m[1]);
        o.value = m[0];
      });
      var speed = html('input', 'dv-speed', bar);
      speed.type = 'range'; speed.min = '150'; speed.max = '900'; speed.value = '420'; speed.title = 'Kecepatan';
      var btnPutar = tombol('▶ Putar Alur', 'Animasikan token mengikuti alur', function () { berjalan ? berhenti() : mulai(); }, 'dv-play');

      var logBox = html('div', 'dv-log', stage);
      logBox.hidden = true;
      var logHead = html('div', 'dv-log-head', logBox, 'Jejak alur');
      var logList = html('ol', 'dv-log-list', logBox);
      var tutupLog = html('button', 'dv-log-close', logHead, '×');
      tutupLog.type = 'button';
      tutupLog.addEventListener('click', function () { logBox.hidden = true; });
      var choice = html('div', 'dv-choice', stage);
      choice.hidden = true;

      var token = el('circle', { r: 9, class: 'dv-token' }, gToken);
      token.style.display = 'none';

      var dist = jarakKeFinal(model);
      var berjalan = false, timer = null, raf = null, langkah = 0, kunjungan = {};

      function log(teks, kind, node) {
        var li = html('li', 'dv-log-' + kind, logList);
        if (node) { var c = html('span', 'dv-log-node', li, node); c.title = 'id node'; }
        html('span', null, li, teks);
        logList.scrollTop = logList.scrollHeight;
        if (opsi.onStep) opsi.onStep({ teks: teks, kind: kind, node: node, langkah: langkah });
      }

      function mulai() {
        berhenti();
        berjalan = true;
        btnPutar.textContent = '■ Stop';
        btnPutar.classList.add('on');
        langkah = 0; kunjungan = {};
        logList.innerHTML = '';
        logBox.hidden = false;
        Object.keys(nodeEls).forEach(function (id) { nodeEls[id].classList.remove('dv-visited', 'dv-current'); });
        Object.keys(edgeEls).forEach(function (id) { edgeEls[id].g.classList.remove('dv-walked'); });
        var awal = model.vertices.filter(function (v) { return v.kind === 'initial'; })[0];
        if (!awal) { log('Initial node tidak ditemukan.', 'info'); return selesai(); }
        if (opsi.onStart) opsi.onStart(mode.value);
        kunjungi(awal);
      }

      function berhenti() {
        berjalan = false;
        clearTimeout(timer);
        cancelAnimationFrame(raf);
        token.style.display = 'none';
        choice.hidden = true;
        btnPutar.textContent = '▶ Putar Alur';
        btnPutar.classList.remove('on');
      }

      function selesai() {
        berjalan = false;
        btnPutar.textContent = '▶ Putar Lagi';
        btnPutar.classList.remove('on');
        token.style.display = 'none';
        if (opsi.onEnd) opsi.onEnd();
      }

      function kunjungi(v) {
        if (!berjalan) return;
        langkah++;
        if (langkah > 250) { log('Dihentikan: langkah terlalu banyak.', 'info'); return selesai(); }
        Object.keys(nodeEls).forEach(function (id) { nodeEls[id].classList.remove('dv-current'); });
        if (nodeEls[v.id]) nodeEls[v.id].classList.add('dv-current', 'dv-visited');
        pastikanTerlihat(v.id);
        kunjungan[v.id] = (kunjungan[v.id] || 0) + 1;

        var teks = labelKind(v.kind) + (v.value ? ': ' + v.value.replace(/\n/g, ' ') : '') + (v.lane ? '  — ' + v.lane : '');
        log(teks, v.kind, v.id);

        if (v.kind === 'activityFinal' || v.kind === 'flowFinal') {
          log(v.kind === 'activityFinal' ? 'Selesai (Activity Final).' : 'Alur berhenti (Flow Final).', 'info');
          return selesai();
        }
        var keluar = model.outgoing[v.id] || [];
        if (!keluar.length) { log('Tidak ada alur keluar.', 'info'); return selesai(); }
        if (keluar.length === 1) return jalan(keluar[0]);

        if (mode.value === 'manual') return tanya(v, keluar);
        var pilih = pilihCabang(v, keluar, mode.value === 'pessimistic' && kunjungan[v.id] === 1);
        return jalan(pilih);
      }

      function pilihCabang(v, keluar, alternatif) {
        var urut = keluar.slice().sort(function (a, b) {
          var da = dist[a.target] === undefined ? 1e9 : dist[a.target];
          var db = dist[b.target] === undefined ? 1e9 : dist[b.target];
          if (da !== db) return da - db;
          return negatif(a.guard) - negatif(b.guard);
        });
        return alternatif && urut.length > 1 ? urut[1] : urut[0];
      }

      function tanya(v, keluar) {
        choice.innerHTML = '';
        html('div', 'dv-choice-q', choice, (v.value || 'Pilih cabang') + '');
        keluar.forEach(function (e) {
          var b = html('button', 'dv-choice-btn', choice, e.guard || e.value || ('→ ' + (model.byId[e.target].value || e.target)));
          b.type = 'button';
          b.addEventListener('click', function () { choice.hidden = true; jalan(e); });
        });
        choice.hidden = false;
      }

      function jalan(e) {
        if (!berjalan) return;
        if (e.guard) log('Guard ' + e.guard, 'guard');
        var pts = e.route;
        var L = panjang(pts);
        var durasi = Math.max(250, L / (+speed.value) * 1000);
        var t0 = performance.now();
        token.style.display = '';
        edgeEls[e.id].g.classList.add('dv-walked');
        function frame(now) {
          if (!berjalan) return;
          var f = Math.min(1, (now - t0) / durasi);
          var p = titikPada(pts, f);
          token.setAttribute('cx', p.x);
          token.setAttribute('cy', p.y);
          if (f < 1) raf = requestAnimationFrame(frame);
          else timer = setTimeout(function () { kunjungi(model.byId[e.target]); }, 120);
        }
        raf = requestAnimationFrame(frame);
      }

      return { mulai: mulai, berhenti: berhenti, setMode: function (m) { mode.value = m; } };
    }

    // ukuran awal
    requestAnimationFrame(function () {
      if (opsi.highlight && opsi.highlight.length) highlight(opsi.highlight, true);
      else { highlight([]); opsi.fit === 'lebar' ? fitLebar() : fit(); }
    });
    terapkanVB();

    return {
      model: model,
      svg: svg,
      fit: fit,
      fitLebar: fitLebar,
      zoom: zoom,
      fokus: fokus,
      highlight: highlight,
      player: player,
      info: info
    };
  }

  function negatif(guard) {
    return guard && /^\[\s*(tidak|belum)\b/i.test(guard) ? 1 : 0;
  }

  /** Jarak (jumlah edge) dari setiap node ke Activity Final terdekat — dipakai memilih jalur optimistic. */
  function jarakKeFinal(model) {
    var dist = {};
    var antre = [];
    model.vertices.forEach(function (v) { if (v.kind === 'activityFinal') { dist[v.id] = 0; antre.push(v.id); } });
    while (antre.length) {
      var id = antre.shift();
      (model.incoming[id] || []).forEach(function (e) {
        if (dist[e.source] === undefined) { dist[e.source] = dist[id] + 1; antre.push(e.source); }
      });
    }
    return dist;
  }

  function labelKind(k) {
    return {
      initial: 'Initial Node', action: 'Action', decision: 'Decision', merge: 'Merge',
      activityFinal: 'Activity Final', flowFinal: 'Flow Final', fork: 'Fork', join: 'Join', text: 'Teks'
    }[k] || k;
  }

  var _uid = 0;
  function uid() { _uid += 1; return 'v' + _uid + Math.random().toString(36).slice(2, 6); }

  /** Ikon kecil komponen untuk tabel (SVG inline). */
  function ikon(key) {
    var s = {
      initial: '<circle cx="20" cy="14" r="8" fill="currentColor"/>',
      action: '<rect x="4" y="5" width="32" height="18" rx="6" fill="none" stroke="currentColor" stroke-width="2"/>',
      decision: '<path d="M20 2 36 14 20 26 4 14Z" fill="none" stroke="currentColor" stroke-width="2"/><text x="20" y="17" font-size="8" text-anchor="middle" fill="currentColor">?</text>',
      merge: '<path d="M20 6 28 14 20 22 12 14Z" fill="none" stroke="currentColor" stroke-width="2"/>',
      controlFlow: '<path d="M4 14H32" stroke="currentColor" stroke-width="2"/><path d="M30 9 37 14 30 19Z" fill="currentColor"/>',
      guard: '<path d="M2 20H36" stroke="currentColor" stroke-width="1.5"/><text x="19" y="13" font-size="10" font-weight="700" text-anchor="middle" fill="currentColor">[g]</text>',
      swimlane: '<rect x="3" y="3" width="34" height="22" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M14.3 3V25M25.6 3V25M3 9H37" stroke="currentColor" stroke-width="1.5"/>',
      activityFinal: '<circle cx="20" cy="14" r="10" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="20" cy="14" r="5.5" fill="currentColor"/>',
      flowFinal: '<circle cx="20" cy="14" r="10" fill="none" stroke="currentColor" stroke-width="2"/><path d="M13 7 27 21M27 7 13 21" stroke="currentColor" stroke-width="2"/>',
      forkJoin: '<rect x="4" y="11" width="32" height="6" rx="1" fill="currentColor"/>'
    }[key] || '';
    return '<svg viewBox="0 0 40 28" width="40" height="28" aria-hidden="true">' + s + '</svg>';
  }

  global.DrawioViewer = {
    parse: parse,
    load: load,
    stats: stats,
    createViewer: createViewer,
    ikon: ikon,
    KOMPONEN: KOMPONEN,
    _internal: { parseStyle: parseStyle, htmlToText: htmlToText, route: route, jarakKeFinal: jarakKeFinal, negatif: negatif }
  };
})(typeof window !== 'undefined' ? window : globalThis);
