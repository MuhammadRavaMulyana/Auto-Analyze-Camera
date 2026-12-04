/*
 * tool-photo-zoom.js
 * Tambahan untuk halaman Parameter Monitoring ("Grafik per Tool"):
 *   1) Kolom kiri  : grafik bisa di-zoom in / out (tombol + / - / reset, Ctrl+scroll, geser dengan drag)
 *   2) Kolom kanan : foto tool dari program kamera, tingginya otomatis sama dengan tumpukan grafik
 *
 * Cara pakai: taruh file ini di folder static, lalu tambahkan SATU baris di halaman monitoring
 * (sebelum </body>):   <script src="/static/tool-photo-zoom.js" defer></script>
 * Foto ada di folder   static/tool-img/<nama-tool>.jpg   (contoh: edge-position.jpg, rear-edge-1.jpg)
 *
 * Tidak perlu mengubah kode lain. Skrip mencari judul kartu tool (mis. "Edge Position")
 * lalu membungkus grafik di bawahnya. Kalau grafik digambar ulang saat ganti tanggal / shift,
 * skrip otomatis jalan lagi.
 */
(function () {
  'use strict';

  /* ===================== PENGATURAN (boleh diubah) ===================== */
  // Alamat foto otomatis = folder tempat file .js ini berada + "tool-img/".
  // Jadi selama tool-photo-zoom.js dan folder tool-img/ ada berdampingan (dan ikut di-push),
  // foto muncul di komputer siapa pun yang menjalankan proyek ini, di alamat/port apa pun.
  var SELF = document.currentScript && document.currentScript.src;
  var AUTO_BASE = SELF ? SELF.replace(/[^\/]*([?#].*)?$/, '') + 'tool-img/' : '/static/tool-img/';

  var CFG = {
    imgBase: AUTO_BASE,            // kalau perlu, ganti manual, mis. '/static/tool-img/'
    imgExt: '.jpg',
    photoWidth: 300,               // lebar kolom foto (px) di layar lebar
    minZoom: 1,
    maxZoom: 16,
    zoomStep: 1.5,                 // kelipatan tiap klik + / -
    minChartWidth: 150,            // svg/canvas lebih kecil dari ini dianggap ikon, bukan grafik
    // Kalau nama tool di web berbeda dengan nama file foto, isi di sini:
    //   'nama-di-web' : 'nama-file-foto'    (keduanya huruf kecil, spasi jadi '-')
    aliases: {}
  };

  /* Daftar tool yang punya foto (nama sama dengan Gambar 1-33 di dokumen Word) */
  var TOOLS = [
    'EDGE POSITION', 'FRONT EDGE 1', 'REAR EDGE 1', 'FRONT EDGE 2', 'REAR EDGE 2', 'FRONT EDGE 3',
    'REAR EDGE 3', 'JIG EDGE', 'X-AXIS FRONT IN', 'X-AXIS FRONT OUT', 'X-AXIS REAR OUT', 'Y-AXIS WIDTH',
    'REAR 1', 'X-AXIS REAR IN', 'FRONT 1', 'FRONT 2', 'FRONT 3', 'FRONT 4', 'SWASH TO JIG', 'PART 1',
    'PART 2', 'FRONT FAIL OUT 1', 'FRONT FAIL OUT 2', 'FRONT FAIL OUT 3', 'FRONT FAIL IN 1',
    'FRONT FAIL IN 2', 'FRONT FAIL IN 3', 'REAR FAIL IN 1', 'REAR FAIL IN 2', 'REAR FAIL IN 3',
    'REAR FAIL OUT 1', 'REAR FAIL OUT 2', 'REAR FAIL OUT 3'
  ];
  /* ===================================================================== */

  var slug = function (s) {
    return String(s).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  };
  var KNOWN = {};
  TOOLS.forEach(function (n) { KNOWN[slug(n)] = n; });

  /* ---------- CSS ---------- */
  var css = [
    '.zp-body{display:grid;grid-template-columns:minmax(0,1fr) ' + CFG.photoWidth + 'px;gap:14px;align-items:stretch;padding:0 0 0 0}',
    '.zp-body.zp-nophoto{grid-template-columns:minmax(0,1fr)}',
    '.zp-left{min-width:0;display:flex;flex-direction:column;gap:8px}',
    '.zp-bar{display:flex;align-items:center;gap:6px;font:12px/1.2 system-ui,sans-serif;color:#9fb0c8;flex-wrap:wrap}',
    '.zp-bar button{all:unset;cursor:pointer;min-width:28px;height:26px;padding:0 8px;box-sizing:border-box;text-align:center;line-height:26px;',
    '  border:1px solid #2d3b55;border-radius:6px;background:#16213a;color:#dbe6f7;font-weight:600}',
    '.zp-bar button:hover{background:#22314f;border-color:#4a76c9}',
    '.zp-bar button:focus-visible{outline:2px solid #4a9bff;outline-offset:1px}',
    '.zp-bar .zp-pct{min-width:48px;text-align:center;color:#dbe6f7;font-variant-numeric:tabular-nums}',
    '.zp-bar .zp-hint{margin-left:auto;opacity:.65}',
    '.zp-scroll{overflow-x:auto;overflow-y:hidden;position:relative;scrollbar-width:thin;cursor:default}',
    '.zp-scroll.zp-zoomed{cursor:grab}',
    '.zp-scroll.zp-drag{cursor:grabbing;user-select:none}',
    '.zp-inner{position:relative;min-width:100%}',
    '.zp-inner>svg,.zp-inner>canvas{display:block}',
    '.zp-right{position:relative;min-height:220px;border:1px solid #2d3b55;border-radius:10px;background:#0b1424;overflow:hidden;cursor:zoom-in}',
    '.zp-right img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;display:block}',
    '.zp-cap{position:absolute;left:0;right:0;bottom:0;padding:5px 8px;font:11px/1.3 system-ui,sans-serif;color:#cfe0ff;',
    '  background:linear-gradient(transparent,rgba(5,10,20,.85));pointer-events:none}',
    '@media (max-width:900px){.zp-body{grid-template-columns:minmax(0,1fr)}.zp-right{height:260px}}',
    '.zp-lightbox{position:fixed;inset:0;z-index:99999;background:rgba(3,7,14,.92);display:flex;align-items:center;justify-content:center;cursor:zoom-out;padding:24px}',
    '.zp-lightbox img{max-width:100%;max-height:100%;object-fit:contain;border-radius:8px}',
    '.zp-lightbox span{position:absolute;top:14px;left:20px;color:#dbe6f7;font:600 14px system-ui,sans-serif}'
  ].join('\n');
  var st = document.createElement('style');
  st.id = 'zp-style';
  st.textContent = css;
  document.head.appendChild(st);

  /* ---------- util ---------- */
  var isChart = function (el) {
    if (!el || el.closest('.zp-bar') || el.closest('.zp-right')) return false;
    var tag = el.tagName.toLowerCase();
    if (tag !== 'svg' && tag !== 'canvas') return false;
    var w = el.getBoundingClientRect().width || el.clientWidth || +el.getAttribute('width') || 0;
    return w >= CFG.minChartWidth;
  };
  var charts = function (root) {
    return Array.prototype.filter.call(root.querySelectorAll('canvas,svg'), function (e) {
      return isChart(e) && !e.parentElement.closest('svg');
    });
  };
  var resizeTimer;
  var fireResize = function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 60);
  };

  /* ---------- zoom ---------- */
  function Zoom(card) {
    this.z = 1;
    this.card = card;
    this.pct = null;
  }
  Zoom.prototype.scrollers = function () { return this.card.querySelectorAll('.zp-scroll'); };
  Zoom.prototype.set = function (nz, anchorX, srcScroller) {
    nz = Math.max(CFG.minZoom, Math.min(CFG.maxZoom, nz));
    if (Math.abs(nz - this.z) < 0.001) return;
    var ref = srcScroller || this.scrollers()[0];
    var oldZ = this.z;
    var ax = anchorX == null ? (ref ? ref.clientWidth / 2 : 0) : anchorX;
    var left = ref ? (ref.scrollLeft + ax) / oldZ : 0;
    this.z = nz;
    var self = this;
    this.scrollers().forEach(function (sc) {
      sc.firstElementChild.style.width = (self.z * 100) + '%';
      sc.classList.toggle('zp-zoomed', self.z > 1);
    });
    if (this.pct) this.pct.textContent = Math.round(this.z * 100) + '%';
    fireResize();
    var target = left * nz - ax;
    // tunggu layout selesai, lalu geser supaya titik di bawah kursor tidak lari
    requestAnimationFrame(function () {
      self.scrollers().forEach(function (sc) { sc.scrollLeft = target; });
    });
  };

  function wrapChart(chart, zoom) {
    if (chart.closest('.zp-inner')) return;
    var scroll = document.createElement('div');
    scroll.className = 'zp-scroll';
    var inner = document.createElement('div');
    inner.className = 'zp-inner';
    inner.style.width = (zoom.z * 100) + '%';
    chart.parentNode.insertBefore(scroll, chart);
    scroll.appendChild(inner);
    inner.appendChild(chart);
    if (zoom.z > 1) scroll.classList.add('zp-zoomed');

    // sinkron geser antar grafik dalam satu kartu
    var lock = false;
    scroll.addEventListener('scroll', function () {
      if (lock) return;
      lock = true;
      var x = scroll.scrollLeft;
      zoom.scrollers().forEach(function (o) { if (o !== scroll) o.scrollLeft = x; });
      lock = false;
    }, { passive: true });

    // Ctrl + scroll = zoom di posisi kursor
    scroll.addEventListener('wheel', function (e) {
      if (!(e.ctrlKey || e.metaKey)) return;
      e.preventDefault();
      var r = scroll.getBoundingClientRect();
      var f = e.deltaY < 0 ? 1.25 : 1 / 1.25;
      zoom.set(zoom.z * f, e.clientX - r.left, scroll);
    }, { passive: false });

    // drag untuk geser
    var down = null;
    scroll.addEventListener('pointerdown', function (e) {
      if (zoom.z <= 1 || e.button !== 0) return;
      down = { x: e.clientX, left: scroll.scrollLeft };
      scroll.classList.add('zp-drag');
      scroll.setPointerCapture(e.pointerId);
    });
    scroll.addEventListener('pointermove', function (e) {
      if (!down) return;
      scroll.scrollLeft = down.left - (e.clientX - down.x);
    });
    var up = function () { down = null; scroll.classList.remove('zp-drag'); };
    scroll.addEventListener('pointerup', up);
    scroll.addEventListener('pointercancel', up);
    scroll.addEventListener('dblclick', function () { zoom.set(1); });
  }

  function lightbox(src, title) {
    var box = document.createElement('div');
    box.className = 'zp-lightbox';
    box.innerHTML = '<span></span><img alt="">';
    box.firstChild.textContent = title;
    box.lastChild.src = src;
    var close = function () { box.remove(); document.removeEventListener('keydown', onKey); };
    var onKey = function (e) { if (e.key === 'Escape') close(); };
    box.addEventListener('click', close);
    document.addEventListener('keydown', onKey);
    document.body.appendChild(box);
  }

  /* ---------- cari kartu tool ---------- */
  function findCards() {
    var found = [];
    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
      acceptNode: function (n) {
        var p = n.parentElement;
        if (!p || /^(SCRIPT|STYLE|OPTION|SELECT|TEXTAREA)$/.test(p.tagName)) return NodeFilter.FILTER_REJECT;
        if (p.closest('.zp-bar,.zp-right,.zp-lightbox')) return NodeFilter.FILTER_REJECT;
        var t = n.nodeValue.trim().replace(/^\d+[\s.\-:)]*/, '');
        return t && KNOWN[slug(t)] ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
      }
    });
    var n;
    while ((n = walker.nextNode())) {
      var heading = n.parentElement;
      var key = slug(n.nodeValue.trim().replace(/^\d+[\s.\-:)]*/, ''));
      // naik sampai ketemu pembungkus yang berisi grafik = kartu tool
      var card = heading;
      while (card && card !== document.body && charts(card).length === 0) card = card.parentElement;
      if (!card || card === document.body) continue;
      // jangan sampai kartu mencakup judul tool lain
      found.push({ card: card, heading: heading, key: key });
    }
    // buang duplikat kartu
    return found.filter(function (f, i) {
      return found.findIndex(function (g) { return g.card === f.card; }) === i;
    });
  }

  function enhance() {
    findCards().forEach(function (f) {
      var card = f.card;
      var zoom = card._zp;

      if (!zoom) {
        zoom = card._zp = new Zoom(card);

        // header kartu = anak langsung kartu yang memuat judul
        var header = f.heading;
        while (header.parentElement && header.parentElement !== card) header = header.parentElement;
        var body = document.createElement('div');
        body.className = 'zp-body';
        var left = document.createElement('div');
        left.className = 'zp-left';

        // toolbar zoom
        var bar = document.createElement('div');
        bar.className = 'zp-bar';
        bar.innerHTML = '<button type="button" data-a="out" title="Zoom out (Ctrl + scroll turun)">&minus;</button>' +
          '<span class="zp-pct">100%</span>' +
          '<button type="button" data-a="in" title="Zoom in (Ctrl + scroll naik)">+</button>' +
          '<button type="button" data-a="reset" title="Kembali 100% (atau klik 2x grafik)">Reset</button>' +
          '<span class="zp-hint">Ctrl + scroll = zoom &middot; drag = geser</span>';
        zoom.pct = bar.querySelector('.zp-pct');
        bar.addEventListener('click', function (e) {
          var a = e.target.closest('button');
          if (!a) return;
          var act = a.getAttribute('data-a');
          if (act === 'in') zoom.set(zoom.z * CFG.zoomStep);
          else if (act === 'out') zoom.set(zoom.z / CFG.zoomStep);
          else zoom.set(1);
        });
        left.appendChild(bar);

        // pindahkan semua isi kartu (selain header) ke kolom kiri
        var kids = Array.prototype.slice.call(card.children).filter(function (c) { return c !== header; });
        kids.forEach(function (c) { left.appendChild(c); });
        body.appendChild(left);

        // kolom kanan: foto
        var name = KNOWN[f.key];
        var file = slug(CFG.aliases[f.key] || f.key);
        var src = CFG.imgBase + file + CFG.imgExt;
        var right = document.createElement('div');
        right.className = 'zp-right';
        var img = new Image();
        img.alt = 'Foto tool ' + name;
        img.loading = 'lazy';
        img.onerror = function () { right.remove(); body.classList.add('zp-nophoto'); };
        img.src = src;
        var cap = document.createElement('div');
        cap.className = 'zp-cap';
        cap.textContent = name;
        right.appendChild(img);
        right.appendChild(cap);
        right.title = 'Klik untuk memperbesar';
        right.addEventListener('click', function () { lightbox(src, name); });
        body.appendChild(right);

        card.appendChild(body);
      }

      // bungkus grafik yang belum terbungkus (juga kalau grafik digambar ulang)
      charts(card).forEach(function (c) { wrapChart(c, zoom); });
    });
  }

  /* ---------- jalan sekarang + tiap halaman berubah ---------- */
  var t;
  var schedule = function () { clearTimeout(t); t = setTimeout(enhance, 120); };
  var start = function () {
    enhance();
    new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
