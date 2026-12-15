/* Только для предпросмотра (сборка с --preview): весь сайт листается внутри одного окна.
   Страницы лежат пакетами в pages/bNN.json, оглавление — в pages/map.json.
   На рабочем сайте этот файл не подключается. */
(function () {
  'use strict';
  var d = document, map = null, cache = {}, home = null, current = 'index.html';
  function toHash(file) { var p = file.replace(/index\.html$/, '').replace(/\/$/, ''); return p ? 'p-' + p.replace(/\//g, '--').replace(/\.html$/, '') : ''; }
  function toFile(hash) { var h = hash.replace(/^#/, ''); if (h.indexOf('p-') !== 0) return null; var p = h.slice(2).replace(/--/g, '/'); return p === '404' ? '404.html' : p + '/index.html'; }
  function json(url) { return fetch(url).then(function (r) { if (!r.ok) throw new Error(String(r.status)); return r.json(); }); }
  function load(file) {
    if (file === 'index.html') return Promise.resolve(home);
    return (map ? Promise.resolve(map) : json('pages/map.json').then(function (m) { map = m; return m; })).then(function (m) {
      var b = m[file] ? file : '404.html';
      if (!m[b]) throw new Error('no page');
      var name = m[b];
      return (cache[name] ? Promise.resolve(cache[name]) : json('pages/' + name).then(function (j) { cache[name] = j; return j; })).then(function (j) { return j[b]; });
    });
  }
  function show(file, anchor, setHash) {
    return load(file).then(function (pg) {
      d.title = pg.t;
      d.body.className = pg.c;
      d.body.innerHTML = pg.h;
      current = file;
      if (setHash) { try { history.replaceState(null, '', '#' + toHash(file)); } catch (e) { location.hash = toHash(file); } }
      if (window.FO_init) window.FO_init();
      var el = anchor && d.getElementById(anchor);
      if (el) el.scrollIntoView(); else window.scrollTo(0, 0);
    });
  }
  function start() {
    home = { t: d.title, c: d.body.className, h: d.body.innerHTML };
    d.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey) return;
      var a = e.target.closest && e.target.closest('a[href]');
      if (!a) return;
      var href = a.getAttribute('href');
      if (/^(https?:|tel:|mailto:)/.test(href)) return;
      e.preventDefault();
      if (href.charAt(0) === '#') { var t = d.getElementById(href.slice(1)); if (t) t.scrollIntoView({ behavior: 'smooth' }); return; }
      var parts = href.split('#');
      show(parts[0], parts[1], true).catch(function () {});
    });
    window.addEventListener('hashchange', function () {
      var f = toFile(location.hash) || (location.hash ? null : 'index.html');
      if (f && f !== current) show(f, null, false).catch(function () {});
    });
    var first = toFile(location.hash);
    if (first) show(first, null, false).catch(function () {});
  }
  if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', start); else start();
})();
