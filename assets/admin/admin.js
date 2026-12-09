/* Админка «Фабрики окон»: редактор страницы, списки, таблица мета-тегов, меню, заявки, загрузка фото. Без библиотек. */
(() => {
  'use strict';

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const csrf = ($('meta[name=csrf]') || {}).content || '';
  const data = id => { const n = document.getElementById(id); return n ? JSON.parse(n.textContent) : null; };
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  const escA = s => esc(s).replace(/"/g, '&quot;');
  const plain = s => String(s || '').replace(/<[^>]+>/g, '').replace(/\[([^\]]+)\]\([^)]*\)/g, '$1').replace(/\*\*/g, '');

  /** Элемент: h('div', {class: 'x', onclick: fn}, дети…) */
  function h(tag, attrs, ...kids) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k === 'html') n.innerHTML = v;
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else if (v === true) n.setAttribute(k, '');
      else n.setAttribute(k, v);
    }
    for (const c of kids.flat(Infinity)) if (c != null && c !== false) n.append(c.nodeType ? c : document.createTextNode(String(c)));
    return n;
  }

  const ICONS = {
    plus: '<path d="M12 5v14M5 12h14"/>', x: '<path d="M6 6l12 12M18 6 6 18"/>', up: '<path d="m6 14 6-6 6 6"/>', down: '<path d="m6 10 6 6 6-6"/>',
    trash: '<path d="M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13"/>', arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>', check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    list: '<path d="M9 7h11M9 12h11M9 17h11"/><circle cx="4.5" cy="7" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="17" r="1"/>',
    image: '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.7"/><path d="m4 17 5-4.5 4 3.500 3-2.500 4.500 3.500"/>',
    copy: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
    home: '<path d="M4 11.5 12 4l8 7.5V19a1 1 0 0 1-1 1h-4.5v-5.500h-5V20H5a1 1 0 0 1-1-1z"/>', chev: '<path d="m9 6 6 6-6 6"/>',
    page: '<path d="M7 3h8l4 4v12a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M15 3v4h4"/>',
    edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.500 6.500 4 4"/>',
  };
  const ic = name => { const s = h('span', { html: '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>' }); return s.firstChild; };
  const ib = (name, label, fn, dis) => h('button', { class: 'ib', type: 'button', 'aria-label': label, title: label, disabled: dis, onclick: e => { e.preventDefault(); e.stopPropagation(); fn(e); } }, ic(name));

  let toastT;
  function toast(msg, err, html) {
    const t = $('#toast');
    if (!t) return;
    t.className = 'toast is-on' + (err ? ' is-err' : '');
    if (html) t.innerHTML = msg; else t.textContent = msg;
    clearTimeout(toastT);
    toastT = setTimeout(() => { t.className = 'toast'; }, err ? 9000 : 5000);
  }

  async function api(action, body, form) {
    try {
      const r = await fetch('/admin/?a=' + action, {
        method: 'POST', credentials: 'same-origin',
        headers: Object.assign({ 'X-CSRF': csrf, 'Accept': 'application/json' }, form ? {} : { 'Content-Type': 'application/json' }),
        body: form ? body : JSON.stringify(body),
      });
      try { return await r.json(); } catch (e) { return { ok: false, error: 'Сервер ответил непонятно (код ' + r.status + '). Обновите страницу и повторите.' }; }
    } catch (e) { return { ok: false, error: 'Нет связи с сайтом. Проверьте интернет и повторите.' }; }
  }

  /** Окно поверх страницы. Возвращает {el, body, close}. */
  function modal(title, onclose) {
    const body = h('div', { class: 'dlg-b' });
    const d = h('dialog', { class: 'dlg' }, h('div', { class: 'dlg-h' }, h('h2', null, title), ib('x', 'Закрыть', () => d.close())), body);
    d.addEventListener('close', () => { d.remove(); if (onclose) onclose(); });
    d.addEventListener('click', e => { if (e.target === d) d.close(); });
    document.body.append(d);
    return { el: d, body, close: () => d.close(), open: () => d.showModal() };
  }

  function confirmBox(text, okLabel) {
    return new Promise(res => {
      let ok = false;
      const m = modal('Подтвердите', () => res(ok));
      m.body.append(h('p', null, text), h('div', { class: 'dlg-f' },
        h('button', { class: 'btn btn-o', type: 'button', onclick: () => m.close() }, 'Отмена'),
        h('button', { class: 'btn btn-a', type: 'button', onclick: () => { ok = true; m.close(); } }, okLabel || 'Да')));
      m.open();
    });
  }

  // Формы с подтверждением: data-confirm="вопрос"
  document.addEventListener('submit', e => {
    const f = e.target;
    if (!f.matches || !f.matches('form[data-confirm]') || f.dataset.ok) return;
    e.preventDefault();
    const sub = e.submitter;
    confirmBox(f.dataset.confirm).then(ok => { if (!ok) return; f.dataset.ok = '1'; if (f.requestSubmit) f.requestSubmit(sub); else f.submit(); });
  });

  // ───────────────────────── Поля ─────────────────────────

  const ctx = { mark() {}, L: { pages: [], icons: {}, wins: {}, photos: [], tpl: {}, prices: {} } };
  const resolve = s => String(s || '').replace(/\{[a-z_]+(?::[a-z0-9_\-]+)?\}/g, m => (m in ctx.L.tpl ? ctx.L.tpl[m] : m));
  const grow = t => { t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight + 4, 520) + 'px'; };

  function fText(o, k, label, opt = {}) {
    const inp = opt.area
      ? h('textarea', { rows: opt.rows || 2, placeholder: opt.ph, class: opt.mono ? 'mono' : null, spellcheck: opt.mono ? 'false' : null })
      : h('input', { type: opt.type || 'text', placeholder: opt.ph, class: opt.mono ? 'mono' : null, list: opt.list, spellcheck: opt.mono ? 'false' : null, autocapitalize: opt.mono ? 'none' : null, required: opt.req });
    inp.value = o[k] == null ? '' : String(o[k]);
    const cnt = opt.count ? h('span', { class: 'f-c' }) : null;
    const upd = () => {
      if (cnt) {
        const n = [...resolve(plain(inp.value || inp.placeholder || ''))].length;
        cnt.textContent = n + ' зн.' + (inp.value ? '' : ' (авто)');
        cnt.className = 'f-c' + (n >= opt.count[0] && n <= opt.count[1] ? ' is-ok' : (n > opt.count[1] * 1.15 || n === 0 ? ' is-bad' : ''));
      }
    };
    inp.addEventListener('input', () => { o[k] = inp.value; upd(); if (opt.area) grow(inp); ctx.mark(); if (opt.on) opt.on(inp.value); });
    upd();
    if (opt.area) requestAnimationFrame(() => grow(inp));
    const lab = h('label', { class: 'f' + (opt.wide ? ' f-x' : '') }, h('span', { class: 'f-l' }, h('span', null, label), cnt), inp, opt.hint ? h('span', { class: 'f-h', html: opt.hint }) : null);
    lab._input = inp; lab._upd = upd;
    return lab;
  }

  function fSelect(o, k, label, options, opt = {}) {
    const sel = h('select', null, options.map(([v, t]) => h('option', { value: v }, t)));
    sel.value = o[k] == null ? '' : String(o[k]);
    if (sel.selectedIndex < 0) { sel.append(h('option', { value: String(o[k]) }, String(o[k]))); sel.value = String(o[k]); }
    sel.addEventListener('change', () => { o[k] = sel.value; ctx.mark(); if (opt.on) opt.on(sel.value); });
    return h('label', { class: 'f' }, h('span', { class: 'f-l' }, label), sel, opt.hint ? h('span', { class: 'f-h', html: opt.hint }) : null);
  }

  function fCheck(o, k, label, hint) {
    const c = h('input', { type: 'checkbox' });
    c.checked = !!o[k];
    c.addEventListener('change', () => { o[k] = c.checked; ctx.mark(); });
    return h('label', { class: 'chk' }, c, h('span', null, label, hint ? h('small', null, hint) : null));
  }

  const fPage = (o, k, label, opt = {}) => fText(o, k, label, Object.assign({ list: 'dl-pages', mono: true, ph: '/adres/stranicy/' }, opt));

  /** Кнопка выбора с окном вариантов. show(value) → [картинка-узел, подпись]; fill(body, pick) наполняет окно. */
  function picker(label, get, show, fill, title) {
    const v = h('span', { class: 'pk-v' }), t = h('span');
    const upd = () => { const [node, text] = show(get()); v.replaceChildren(node || ''); t.textContent = text; };
    const btn = h('button', { class: 'pk', type: 'button', onclick: () => { const m = modal(title || label); fill(m.body, val => { m.close(); upd(); ctx.mark(); }); m.open(); } }, v, t);
    upd();
    return h('div', { class: 'f' }, h('span', { class: 'f-l' }, label), btn);
  }
  const svg = html => { const s = h('span', { html }); return s.firstChild; };
  const optBtn = (node, text, cur, fn) => h('button', { class: 'opt' + (cur ? ' is-cur' : ''), type: 'button', onclick: fn }, node, h('span', null, text));

  function fIcon(o, k, label) {
    const I = ctx.L.icons;
    return picker(label, () => o[k], val => (val && I[val] ? [svg(I[val]), val] : [null, 'Без значка']),
      (body, done) => body.append(h('div', { class: 'opt-g' }, optBtn(ic('x'), 'Без значка', !o[k], () => { o[k] = ''; done(); }),
        Object.keys(I).map(n => optBtn(svg(I[n]), n, o[k] === n, () => { o[k] = n; done(); })))), 'Значок');
  }

  /** Картинка: null — автоматически, '' — без картинки, win:вид или photo:имя. opt.photo — только фото, значение без префикса. */
  function fArt(o, k, label, opt = {}) {
    const L = ctx.L, pre = opt.photo ? '' : 'photo:';
    const photo = n => L.photos.find(p => p.n === n);
    const show = val => {
      if (val == null) return [null, 'Автоматически' + (opt.autoText ? ': ' + opt.autoText : '')];
      if (val === '') return [null, opt.noneText || 'Без картинки'];
      const s = String(val);
      if (s.startsWith('win:') && L.wins[s.slice(4)]) return [svg(L.wins[s.slice(4)][1]), 'Рисунок: ' + L.wins[s.slice(4)][0]];
      const n = s.startsWith('photo:') ? s.slice(6) : s, p = photo(n);
      return [p ? h('img', { src: p.u, alt: '' }) : ic('image'), 'Фото: ' + n + (p ? '' : ' (нет файла)')];
    };
    return picker(label, () => o[k], show, (body, done) => {
      const set = v => { o[k] = v; done(); };
      const top = h('div', { class: 'btns' });
      if (opt.auto) top.append(h('button', { class: 'btn btn-o btn-s', type: 'button', onclick: () => set(null) }, 'Автоматически'));
      if (!opt.req) top.append(h('button', { class: 'btn btn-o btn-s', type: 'button', onclick: () => set('') }, opt.noneText || 'Без картинки'));
      body.append(top);
      if (!opt.photo && !opt.nowin) body.append(h('h3', null, 'Рисунки'), h('div', { class: 'opt-g' }, Object.keys(L.wins).map(w => optBtn(svg(L.wins[w][1]), L.wins[w][0], o[k] === 'win:' + w, () => set('win:' + w)))));
      body.append(h('h3', null, 'Фото'), h('div', { class: 'opt-g' }, L.photos.map(p => optBtn(h('img', { src: p.u, alt: '', loading: 'lazy' }), p.n, o[k] === pre + p.n, () => set(pre + p.n)))),
        h('p', { class: 'sub' }, 'Свои снимки загружаются в разделе «Фото».'));
    }, 'Картинка');
  }

  // Текст с вёрсткой: абзацы, подзаголовки, списки, ссылки
  function serialize(node, top) {
    let out = '', buf = '';
    const BLOCK = ['p', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote'], MAP = { b: 'strong', i: 'em', div: 'p', h1: 'h3', h2: 'h3', h5: 'h4', h6: 'h4' };
    const flush = () => { if (buf.replace(/<br>|\s| /g, '') !== '') out += '<p>' + buf.trim() + '</p>'; buf = ''; };
    node.childNodes.forEach(c => {
      if (c.nodeType === 3) { const t = esc(c.nodeValue); if (top) buf += t; else out += t; return; }
      if (c.nodeType !== 1) return;
      let t = c.tagName.toLowerCase();
      t = MAP[t] || t;
      if (['script', 'style', 'iframe', 'object'].includes(t)) return;
      const inner = serialize(c, false);
      let s;
      if (t === 'br') s = '<br>';
      else if (t === 'a') { const href = (c.getAttribute('href') || '').trim(); s = /^(\/|#|https?:|mailto:|tel:|\{[a-z_]+\}$)/i.test(href) ? '<a href="' + escA(href) + '"' + (/^(https?:|\{)/i.test(href) ? ' target="_blank" rel="noopener"' : '') + '>' + inner + '</a>' : inner; }
      else if (t === 'strong' || t === 'em') s = inner.trim() === '' ? inner : '<' + t + '>' + inner + '</' + t + '>';
      else if (BLOCK.includes(t)) {
        if (top) flush();
        const empty = inner.replace(/<br>|\s| /g, '') === '';
        s = empty ? '' : '<' + t + '>' + (t === 'p' || t === 'h3' || t === 'h4' ? inner.replace(/(<br>)+$/, '').trim() : inner) + '</' + t + '>';
        out += s; return;
      } else s = inner;
      if (top) buf += s; else out += s;
    });
    if (top) flush();
    return out;
  }

  function fRich(o, k, label) {
    const ed = h('div', { class: 'rt-e', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': label });
    ed.innerHTML = o[k] || '';
    const sync = () => { o[k] = serialize(ed, true); ctx.mark(); };
    const cmd = (name, val) => { ed.focus(); try { document.execCommand(name, false, val); } catch (e) { /* команда не поддерживается */ } sync(); };
    const inTag = tag => { let n = (getSelection().anchorNode || ed); while (n && n !== ed) { if (n.nodeType === 1 && n.tagName.toLowerCase() === tag) return true; n = n.parentNode; } return false; };
    ed.addEventListener('input', sync);
    ed.addEventListener('paste', e => { e.preventDefault(); const t = (e.clipboardData || window.clipboardData).getData('text/plain'); document.execCommand('insertText', false, t); });
    ed.addEventListener('focus', () => { try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* не страшно */ } });
    const link = () => {
      const sel = getSelection();
      const range = sel.rangeCount && ed.contains(sel.anchorNode) ? sel.getRangeAt(0).cloneRange() : null;
      const st = { url: '' };
      const m = modal('Ссылка');
      const go = () => {
        const url = st.url.trim();
        m.close();
        if (!url) return;
        ed.focus();
        const s2 = getSelection();
        if (range) { s2.removeAllRanges(); s2.addRange(range); }
        if (!range || range.collapsed) {
          const pg = ctx.L.pages.find(p => p[0] === url);
          document.execCommand('insertHTML', false, '<a href="' + escA(url) + '">' + esc(pg ? pg[1] : url) + '</a>');
        } else document.execCommand('createLink', false, url);
        sync();
      };
      const f = fText(st, 'url', 'Куда ведёт ссылка', { list: 'dl-pages', mono: true, ph: '/adres/ или https://…', hint: 'Начните печатать название или адрес страницы сайта.' });
      m.body.append(f, h('div', { class: 'dlg-f' }, h('button', { class: 'btn btn-o', type: 'button', onclick: () => m.close() }, 'Отмена'), h('button', { class: 'btn btn-a', type: 'button', onclick: go }, 'Поставить ссылку')));
      m.open();
      f._input.focus();
      f._input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); go(); } });
    };
    const tb = (text, title, fn) => h('button', { type: 'button', title, 'aria-label': title, onmousedown: e => e.preventDefault(), onclick: fn }, text);
    const bar = h('div', { class: 'rt-b', role: 'toolbar', 'aria-label': 'Оформление текста' },
      tb(h('b', null, 'Ж'), 'Жирный', () => cmd('bold')),
      tb(h('i', null, 'К'), 'Курсив', () => cmd('italic')),
      tb('Подзаголовок', 'Подзаголовок или обычный абзац', () => cmd('formatBlock', inTag('h3') ? 'p' : 'h3')),
      tb(ic('list'), 'Список', () => cmd('insertUnorderedList')),
      tb('1.', 'Нумерованный список', () => cmd('insertOrderedList')),
      tb(ic('link'), 'Ссылка', link),
      tb('Убрать ссылку', 'Убрать ссылку', () => cmd('unlink')));
    return h('div', { class: 'f' }, h('span', { class: 'f-l' }, label), h('div', { class: 'rt' }, bar, ed));
  }

  /** Список строк. cols: [[индекс, подпись, тип, настройки]], тип: text | area | page | icon | art | photo. */
  function fRows(o, k, label, cols, opt = {}) {
    if (!Array.isArray(o[k])) o[k] = [];
    const box = h('div', { class: 'rws' });
    const field = (row, [i, lab, type, fo]) => {
      if (row[i] == null && type !== 'art') row[i] = '';
      if (type === 'icon') return fIcon(row, i, lab);
      if (type === 'art') return fArt(row, i, lab, fo || {});
      if (type === 'photo') return fArt(row, i, lab, { photo: true, req: true });
      if (type === 'page') return fPage(row, i, lab, fo || {});
      return fText(row, i, lab, Object.assign({ area: type === 'area' }, fo || {}));
    };
    const sync = () => { if (opt.sync) opt.sync(); };
    const draw = () => {
      box.replaceChildren(...o[k].map((row, n) => {
        if (!Array.isArray(row)) row = o[k][n] = [row];
        const move = d => { const a = o[k]; [a[n], a[n + d]] = [a[n + d], a[n]]; ctx.mark(); draw(); };
        return h('div', { class: 'rw' }, h('div', { class: 'rw-f' + (cols.length === 2 ? ' rw-2' : '') }, cols.map(c => field(row, c))),
          h('div', { class: 'rw-c' }, ib('up', 'Выше', () => move(-1), n === 0), ib('down', 'Ниже', () => move(1), n === o[k].length - 1),
            ib('trash', 'Удалить', () => { o[k].splice(n, 1); ctx.mark(); draw(); })));
      }));
      sync();
    };
    draw();
    box.addEventListener('input', sync);
    const add = h('button', { class: 'btn btn-o btn-s add', type: 'button', onclick: () => { o[k].push(cols.map(() => '')); ctx.mark(); draw(); const last = box.lastChild; if (last) { const f = $('input,textarea', last); if (f) f.focus(); } } }, ic('plus'), opt.add || 'Добавить');
    return h('div', { class: 'f' }, label ? h('span', { class: 'f-l' }, label) : null, opt.hint ? h('span', { class: 'f-h' }, opt.hint) : null, box, add);
  }

  /** Список страниц (адресов). */
  function fPages(o, k, label, opt = {}) {
    if (!Array.isArray(o[k])) o[k] = [];
    const wrap = { rows: o[k].map(v => [v]) };
    return fRows(wrap, 'rows', label, [[0, 'Страница', 'page']], { add: opt.add || 'Добавить страницу', hint: opt.hint, sync: () => { o[k] = wrap.rows.map(r => String(r[0] || '').trim()).filter(Boolean); } });
  }

  /** Таблица блока: b[2] — шапка, b[3] — строки. */
  function fTable(b) {
    if (!Array.isArray(b[2]) || !b[2].length) b[2] = ['', ''];
    if (!Array.isArray(b[3])) b[3] = [];
    const wrap = h('div', { class: 'tw' });
    const cell = (arr, i) => { const t = h('textarea', { rows: 1 }); t.value = arr[i] == null ? '' : arr[i]; t.addEventListener('input', () => { arr[i] = t.value; grow(t); ctx.mark(); }); requestAnimationFrame(() => grow(t)); return t; };
    const draw = () => {
      const cols = b[2].length;
      b[3].forEach(r => { while (r.length < cols) r.push(''); });
      const head = h('tr', null, b[2].map((_, i) => h('th', null, cell(b[2], i))), h('th'));
      const del = h('tr', null, b[2].map((_, i) => h('td', null, ib('trash', 'Удалить столбец', () => { if (b[2].length < 2) return; b[2].splice(i, 1); b[3].forEach(r => r.splice(i, 1)); ctx.mark(); draw(); }, cols < 2))), h('td'));
      const rows = b[3].map((r, n) => h('tr', null, b[2].map((_, i) => h('td', null, cell(r, i))), h('td', null, ib('trash', 'Удалить строку', () => { b[3].splice(n, 1); ctx.mark(); draw(); }))));
      wrap.replaceChildren(h('table', null, h('thead', null, head), h('tbody', null, rows, del)));
    };
    draw();
    return h('div', { class: 'f' }, h('span', { class: 'f-l' }, 'Таблица'), h('span', { class: 'f-h' }, 'Первая строка — шапка. На телефоне каждая строка таблицы на сайте становится карточкой с подписями из шапки.'), wrap,
      h('div', { class: 'btns' },
        h('button', { class: 'btn btn-o btn-s', type: 'button', onclick: () => { b[3].push(b[2].map(() => '')); ctx.mark(); draw(); } }, ic('plus'), 'Строка'),
        h('button', { class: 'btn btn-o btn-s', type: 'button', onclick: () => { b[2].push(''); b[3].forEach(r => r.push('')); ctx.mark(); draw(); } }, ic('plus'), 'Столбец')));
  }

  /** Сворачиваемая группа полей. */
  const group = (title, sub, open, ...kids) => h('details', { class: 'grp', open }, h('summary', null, h('h2', null, title, sub ? h('small', null, sub) : null)), h('div', { class: 'grp-b' }, kids));
  const INLINE_HINT = 'Ссылка: [слова](/adres/). Жирный: **слова**. Цена и сроки из настроек: {p:pvc}, {t:warranty}.';

  // ───────────────────────── Блоки страницы ─────────────────────────

  const T = (b, i, label, opt) => { if (b[i] == null) b[i] = ''; return fText(b, i, label, opt); };
  const BT = {
    p: { n: 'Текст', d: 'Заголовок, абзацы, списки, ссылки', make: () => ['p', '', ''], f: b => [T(b, 1, 'Заголовок раздела'), fRich(b, 2, 'Текст')] },
    cards: { n: 'Карточки', d: 'Плитки с названием, текстом и ссылкой', make: () => ['cards', '', [['', '', '', '']], ''], f: b => [T(b, 1, 'Заголовок блока'), T(b, 3, 'Вводный текст', { area: true }), fRows(b, 2, 'Карточки', [[0, 'Название'], [1, 'Текст', 'area'], [2, 'Ссылка (необязательно)', 'page'], [3, 'Значок', 'icon']], { add: 'Добавить карточку' })] },
    specs: { n: 'Характеристики', d: 'Пары «параметр — значение»', make: () => ['specs', '', [['', '']], ''], f: b => [T(b, 1, 'Заголовок блока'), T(b, 3, 'Вводный текст', { area: true }), fRows(b, 2, 'Строки', [[0, 'Параметр'], [1, 'Значение', 'area']], { add: 'Добавить строку' })] },
    steps: { n: 'Этапы', d: 'Шаги по порядку с номерами', make: () => ['steps', '', [['', '']], ''], f: b => [T(b, 1, 'Заголовок блока'), T(b, 3, 'Вводный текст', { area: true }), fRows(b, 2, 'Шаги', [[0, 'Название шага'], [1, 'Описание', 'area']], { add: 'Добавить шаг' })] },
    table: { n: 'Таблица', d: 'Цены, сравнение, размеры', make: () => ['table', '', ['', ''], [['', '']], ''], f: b => [T(b, 1, 'Заголовок таблицы'), fTable(b), T(b, 4, 'Примечание под таблицей', { area: true })] },
    split: { n: 'Текст с картинкой', d: 'Текст слева, фото или рисунок справа', make: () => ['split', '', '', 'win:w2', ''], f: b => [T(b, 1, 'Заголовок'), fRich(b, 2, 'Текст'), fArt(b, 3, 'Картинка', { req: true }), T(b, 4, 'Подпись к картинке (для поисковиков)')] },
    gallery: { n: 'Галерея', d: 'Лента фотографий с подписями', make: () => ['gallery', '', [], ''], f: b => [T(b, 1, 'Заголовок блока'), T(b, 3, 'Вводный текст', { area: true }), fRows(b, 2, 'Фотографии', [[0, 'Фото', 'photo'], [1, 'Подпись']], { add: 'Добавить фото' })] },
    links: { n: 'Карточки страниц', d: 'Ссылки на выбранные страницы сайта', make: () => ['links', '', [], ''], f: b => [T(b, 1, 'Заголовок блока'), T(b, 3, 'Вводный текст', { area: true }), fPages(b, 2, 'Страницы')] },
    kids: { n: 'Вложенные страницы', d: 'Карточки всех подразделов этой страницы', make: () => ['kids', '', ''], f: b => [T(b, 1, 'Заголовок блока'), T(b, 2, 'Вводный текст', { area: true })] },
    prices: { n: 'Цены типовых окон', d: 'Четыре карточки с ценами из настроек', make: () => ['prices', 'Цены на типовые окна', ''], f: b => [T(b, 1, 'Заголовок блока'), T(b, 2, 'Вводный текст', { area: true })] },
    cta: { n: 'Призыв с кнопками', d: 'Тёмная полоса: «Вызвать замерщика» и WhatsApp', make: () => ['cta', '', ''], f: b => [T(b, 1, 'Заголовок'), T(b, 2, 'Текст', { area: true })] },
    posts: { n: 'Список статей', d: 'Все статьи раздела «Полезное»', make: () => ['posts', ''], f: b => [T(b, 1, 'Заголовок блока')] },
    calc: { n: 'Калькулятор', d: 'Расчёт стоимости окна', make: () => ['calc'], f: () => [h('p', { class: 'sub' }, 'Калькулятор берёт ставки из раздела «Настройки → Цены и сроки».')] },
    contacts: { n: 'Контакты с формой', d: 'Адрес, телефоны и форма заявки', make: () => ['contacts'], f: () => [h('p', { class: 'sub' }, 'Данные берутся из раздела «Настройки → Контакты и график».')] },
    sitemap: { n: 'Карта сайта', d: 'Дерево всех страниц', make: () => ['sitemap'], f: () => [h('p', { class: 'sub' }, 'Список страниц собирается сам.')] },
    html: { n: 'HTML-код', d: 'Для вставки карты, видео или виджета', make: () => ['html', '', '', ''], f: b => [T(b, 1, 'Заголовок блока'), T(b, 2, 'Код', { area: true, mono: true, rows: 6, hint: 'Код выводится как есть. Ошибка в нём может сломать страницу.' }), T(b, 3, 'CSS-класс секции (необязательно)', { mono: true })] },
  };

  function fBlocks(o, k) {
    if (!Array.isArray(o[k])) o[k] = [];
    const box = h('div', { class: 'rws' }), open = new WeakSet();
    const draw = () => {
      box.replaceChildren(...o[k].map((b, n) => {
        const t = BT[b[0]] || { n: b[0], f: () => [h('p', { class: 'sub' }, 'Этот блок редактируется только в исходниках сайта.')] };
        const title = h('span', null, plain(b[1]) || t.d || '');
        const move = d => { const a = o[k]; [a[n], a[n + d]] = [a[n + d], a[n]]; ctx.mark(); draw(); };
        const body = h('div', { class: 'blk-b' });
        const det = h('details', { class: 'blk', open: open.has(b) },
          h('summary', null, h('span', { class: 'blk-t' }, h('b', null, t.n), title),
            h('span', { class: 'blk-c' }, ib('up', 'Выше', () => move(-1), n === 0), ib('down', 'Ниже', () => move(1), n === o[k].length - 1),
              ib('trash', 'Удалить блок', () => confirmBox('Удалить блок «' + t.n + '»?', 'Удалить').then(ok => { if (ok) { o[k].splice(n, 1); ctx.mark(); draw(); } })))), body);
        const fill = () => { if (!body.childNodes.length) body.append(...t.f(b)); };
        if (open.has(b)) fill();
        det.addEventListener('toggle', () => { if (det.open) { open.add(b); fill(); } else open.delete(b); });
        body.addEventListener('input', () => { title.textContent = plain(b[1]) || t.d || ''; });
        return det;
      }));
    };
    draw();
    const add = h('button', { class: 'btn btn-o add', type: 'button', onclick: () => {
      const m = modal('Какой блок добавить');
      m.body.append(h('div', { class: 'opt-l' }, Object.keys(BT).map(key => h('button', { class: 'opt', type: 'button', onclick: () => {
        const b = BT[key].make(); o[k].push(b); open.add(b); ctx.mark(); m.close(); draw(); box.lastChild.scrollIntoView({ behavior: 'smooth', block: 'center' });
      } }, h('span', null, h('b', null, BT[key].n), h('small', null, BT[key].d))))));
      m.open();
    } }, ic('plus'), 'Добавить блок');
    return h('div', { class: 'f' }, box, add);
  }

  // ───────────────────────── Редактор страницы ─────────────────────────

  function editor(D) {
    const F = D.f, L = D.lists, A = D.auto;
    ctx.L = L;
    let dirty = false;
    const saveBtn = $('#ed-save');
    ctx.mark = () => { dirty = true; };
    document.body.append(h('datalist', { id: 'dl-pages' }, L.pages.map(p => h('option', { value: p[0] }, p[1]))));
    const kind = () => F.kind || A.kind;
    const autoTitle = () => { const tail = kind() === 'article' ? '' : ' — цены, заказ'; const h1 = F.h1 || ''; return ([...(h1 + tail + ' | ' + L.brand)].length <= 68 ? h1 + tail : h1) + ' | ' + L.brand; };
    const autoDesc = () => plain(F.lead);

    // Содержание
    const content = h('div', { class: 'ed', 'data-pane': 'content' });
    const fH1 = fText(F, 'h1', 'Заголовок страницы (H1)', { req: true, hint: D.sem && D.sem.h1 && D.sem.h1 !== F.h1 ? 'В семантике: «' + esc(D.sem.h1) + '»' : '', on: () => seoUpd() });
    const fLead = fText(F, 'lead', 'Вводный абзац', { area: true, rows: 3, hint: INLINE_HINT, on: () => seoUpd() });
    if (D.isHome) {
      const P = F.promo || (F.promo = {});
      for (const key of ['pay', 'measure', 'warranty']) if (!Array.isArray(P[key])) P[key] = [];
      content.append(
        group('Первый экран', 'Заголовок, вступление и четыре плитки доверия', true, fH1, fLead,
          fRows(F, 'trust', 'Плитки доверия', [[0, 'Значок', 'icon'], [1, 'Цифра или слово'], [2, 'Подпись']], { add: 'Добавить плитку' })),
        group('Каталог', 'Карточки «Что производим и устанавливаем»', false,
          fRows(F, 'catalog', '', [[0, 'Страница', 'page'], [1, 'Картинка', 'art', { req: true }], [2, 'Описание'], [3, 'Подпись оранжевым']], { add: 'Добавить карточку' })),
        group('Три акцента', 'Рассрочка, замер, гарантия', false,
          h('h3', null, 'Оранжевая карточка'), T(P.pay, 0, 'Заголовок'), T(P.pay, 1, 'Текст', { area: true }), T(P.pay, 2, 'Текст ссылки'), fPage(P.pay, 3, 'Страница'),
          h('h3', null, 'Белая карточка'), T(P.measure, 0, 'Заголовок'), T(P.measure, 1, 'Текст', { area: true }), T(P.measure, 2, 'Текст кнопки'),
          h('h3', null, 'Тёмная карточка'), T(P.warranty, 0, 'Заголовок'), T(P.warranty, 1, 'Текст', { area: true }), T(P.warranty, 2, 'Текст ссылки'), fPage(P.warranty, 3, 'Страница')),
        group('Как мы работаем', 'Этапы', false, fRows(F, 'steps', '', [[0, 'Название шага'], [1, 'Описание', 'area']], { add: 'Добавить шаг' })),
        group('Наши работы', 'Лента фотографий', false, fRows(F, 'works', '', [[0, 'Фото', 'photo'], [1, 'Подпись']], { add: 'Добавить фото' })),
        group('Преимущества', '«Почему окна заказывают у производителя»', false, fRows(F, 'adv', '', [[0, 'Значок', 'icon'], [1, 'Заголовок'], [2, 'Текст', 'area']], { add: 'Добавить' })),
        group('Профильные системы', 'Плитки брендов', false, fRows(F, 'systems', '', [[0, 'Название'], [1, 'Что это'], [2, 'Страница', 'page']], { add: 'Добавить систему' })),
        group('Сервис', '«От замера до гарантии»', false, fRows(F, 'service', '', [[0, 'Значок', 'icon'], [1, 'Страница', 'page'], [2, 'Текст', 'area']], { add: 'Добавить' })),
        group('Текст о компании', '', false, T(F, 'about_h', 'Заголовок'), fRich(F, 'about', 'Текст')));
    } else {
      content.append(
        group('Заголовок и вступление', '', true, fH1, fLead,
          fRows(F, 'facts', 'Цифры под заголовком', [[0, 'Цифра или слово'], [1, 'Подпись']], { add: 'Добавить цифру', hint: 'Например: «0 ₸» — «замер и расчёт». Можно оставить пустым.' })),
        group('Блоки страницы', 'Текст, таблицы, карточки, фото — в том порядке, как на сайте', true, fBlocks(F, 'b')));
    }
    content.append(
      group('Вопросы и ответы', 'Блок внизу страницы; попадает в разметку для поисковиков', false,
        D.isHome ? null : T(F, 'faq_h', 'Заголовок блока', { ph: 'Частые вопросы' }),
        fRows(F, 'faq', '', [[0, 'Вопрос'], [1, 'Ответ', 'area']], { add: 'Добавить вопрос' })));
    if (!D.isHome && !D.is404) content.append(group('Смотрите также', 'Карточки похожих страниц в конце', false, fPages(F, 'rel', '')));

    // SEO
    const seo = h('div', { class: 'ed', 'data-pane': 'seo', hidden: true });
    const snip = { u: h('span', { class: 'snip-u' }, L.base + D.path), t: h('span', { class: 'snip-t' }), d: h('span', { class: 'snip-d' }) };
    const fT = fText(F, 't', 'Title: заголовок в поиске и на вкладке браузера', { count: [45, 65], ph: autoTitle(), hint: 'Пусто — соберётся сам из заголовка страницы.', on: () => seoUpd() });
    const fD = fText(F, 'd', 'Description: описание под заголовком в поиске', { area: true, rows: 3, count: [120, 160], ph: autoDesc(), hint: 'Пусто — возьмётся вводный абзац.', on: () => seoUpd() });
    function seoUpd() {
      fT._input.placeholder = autoTitle(); fD._input.placeholder = autoDesc();
      fT._upd(); fD._upd();
      snip.t.textContent = resolve(F.t || autoTitle());
      const d = resolve(plain(F.d || autoDesc()));
      snip.d.textContent = d.length > 170 ? d.slice(0, 168) + '…' : d;
    }
    seo.append(
      group('Как страница выглядит в поиске', '', true,
        D.sem ? h('div', { class: 'f' }, h('span', { class: 'f-l' }, 'Запросы из семантики' + (D.sem.prio ? ' (' + D.sem.prio + ')' : '')), h('div', { class: 'keys' }, h('span', { class: 'k1' }, D.sem.key), (D.sem.keys || []).filter(x => x !== D.sem.key).map(x => h('span', null, x)))) : null,
        fT, fD, h('div', { class: 'f' }, h('span', { class: 'f-l' }, 'Примерный вид в Google'), h('div', { class: 'snip' }, snip.u, snip.t, snip.d))),
      group('Поисковые роботы', 'Индексация, canonical, карта сайта', false,
        fCheck(F, 'noindex', 'Не показывать страницу в поиске (noindex)', 'Страница останется на сайте, но поисковики уберут её из выдачи.'),
        fCheck(F, 'nofollow', 'Не переходить по ссылкам со страницы (nofollow)'),
        fCheck(F, 'nositemap', 'Не включать в sitemap.xml'),
        fText(F, 'canonical', 'Canonical: основной адрес', { mono: true, ph: L.base + D.path, hint: 'Пусто — сама страница. Заполняют, когда эта страница повторяет другую и в поиске должна быть та.' })),
      group('Соцсети и мессенджеры', 'Что видно, когда ссылкой делятся', false,
        fText(F, 'og_t', 'Заголовок', { ph: 'как title' }),
        fText(F, 'og_d', 'Описание', { area: true, ph: 'как description' }),
        fArt(F, 'og_img', 'Картинка', { noneText: 'Общая картинка сайта', nowin: true })));
    seoUpd();

    // Параметры
    const opts = h('div', { class: 'ed', 'data-pane': 'opts', hidden: true });
    if (!D.isHome && !D.is404) {
      opts.append(
        group('Карточка страницы', 'Как страница выглядит в меню, списках и «Смотрите также»', true,
          fText(F, 'n', 'Короткое название', { ph: A.n, hint: 'Пусто — заголовок без города.' }),
          fText(F, 'sum', 'Короткое описание для карточки', { area: true, ph: A.sum, hint: 'Пусто — первое предложение вводного абзаца.' }),
          fArt(F, 'art', 'Картинка в шапке и на карточке', { auto: true, autoText: A.art ? '' : 'без картинки' }),
          fSelect(F, 'price', 'Цена «от»', [['', 'Не показывать']].concat(Object.keys(L.prices).map(key => [key, L.prices[key]])), { hint: 'Видна на карточках страницы и под её заголовком, если в фактах нет своей цены. Она же уходит в разметку для поисковиков. Цены меняются в «Настройки → Цены и сроки».' })),
        group('Место на сайте', 'Тип, родительский раздел, дата', false,
          fSelect(F, 'kind', 'Тип страницы', [['', 'Автоматически: ' + (L.kinds[A.kind] || A.kind)]].concat(Object.keys(L.kinds).map(key => [key, L.kinds[key]])), { hint: 'От типа зависит разметка для поисковиков.' }),
          fPage(F, 'parent', 'Родительская страница', { ph: A.parent, hint: 'Определяет место страницы в структуре сайта и «хлебные крошки». Пусто — по адресу страницы.' }),
          fText(F, 'date', 'Дата статьи', { type: 'date' }),
          fText(F, 'chip', 'Название на плитке городов', { hint: 'Только для страниц городов.' }),
          fText(F, 'area', 'Район обслуживания для разметки', { hint: 'Только для страниц городов.' }),
          fCheck(F, 'plain', 'Служебная страница', 'Без кнопок «Вызвать замерщика» и без формы заявки внизу.'),
          fCheck(F, 'hidden', 'Не показывать в списках подразделов и карте сайта')));
    } else opts.append(h('div', { class: 'card' }, h('p', { class: 'sub' }, D.isHome ? 'У главной страницы нет отдельных параметров: телефон, адрес и цены меняются в «Настройках».' : 'У страницы «Не найдено» нет отдельных параметров.')));

    const root = $('#ed'), more = $('#ed-more');
    root.replaceChildren(content, seo, opts);
    const panes = { content, seo, opts, more };
    const show = name => {
      for (const [k, el] of Object.entries(panes)) el.hidden = k !== name;
      root.hidden = name === 'more';
      $$('#ed-tabs .tab').forEach(t => t.classList.toggle('is-cur', t.dataset.tab === name));
      $('.bar').hidden = name === 'more';
    };
    $$('#ed-tabs .tab').forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));
    const want = new URLSearchParams(location.search).get('tab');
    if (want && panes[want]) show(want);

    const payload = () => ({ path: D.path, f: F });
    saveBtn.addEventListener('click', async () => {
      if (!String(F.h1 || '').trim()) { show('content'); fH1._input.focus(); toast('Заполните заголовок страницы.', true); return; }
      saveBtn.disabled = true;
      const r = await api('page.save', payload());
      saveBtn.disabled = false;
      if (!r.ok) { toast(r.error || 'Не удалось сохранить.', true); return; }
      dirty = false;
      toast(r.held ? 'Сохранено. Страница пока не опубликована.' : 'Сохранено. <a href="' + escA(D.path) + '" target="_blank" rel="noopener">Посмотреть на сайте</a>', false, true);
    });
    $('#ed-pv').addEventListener('click', () => { const f = $('#pv'); f.elements.json.value = JSON.stringify(payload()); f.submit(); });
    addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    document.addEventListener('submit', () => { dirty = false; }, true);
  }

  // ───────────────────────── Список страниц ─────────────────────────

  // Страницы: дерево сайта (главная → разделы → вложенные страницы), при поиске и отборе — обычный список с цепочкой родителей.
  // Строка данных: [адрес, название, H1, раздел первого уровня, пометки, приоритет, родитель, уровень, вложенных страниц]
  function pageList(P) {
    const q = $('#pg-q'), s = $('#pg-s'), f = $('#pg-f'), list = $('#pg-l'), more = $('#pg-m'), cnt = $('#pg-n'), all = $('#pg-x');
    const TAGS = { e: ['Изменена', 'tag-a'], n: ['Создана в админке', ''], h: ['Снята с публикации', 'tag-w'], x: ['Закрыта от поиска', ''], s: ['Служебная', ''] };
    const by = new Map(P.rows.map(r => [r[0], r])), kids = new Map();
    P.rows.forEach(r => { if (r[0] === '/') return; if (!kids.has(r[6])) kids.set(r[6], []); kids.get(r[6]).push(r); });
    const secs = P.rows.filter(r => r[0] !== '/' && kids.has(r[0]));
    const KEY = 'fo-tree';
    let open;
    try { open = new Set(JSON.parse(sessionStorage.getItem(KEY) || '[]')); } catch (e) { open = new Set(); }
    const keep = () => { try { sessionStorage.setItem(KEY, JSON.stringify([...open])); } catch (e) { /* без памяти тоже работает */ } };
    if (s.dataset.v && by.has(s.dataset.v)) s.value = s.dataset.v;
    let shown = 60;
    const href = r => '/admin/?p=page&path=' + encodeURIComponent(r[0]);
    const tags = r => (r[4] || r[5]) ? h('span', { class: 'row-tags' }, [...r[4]].map(c => h('span', { class: 'tag ' + TAGS[c][1] }, TAGS[c][0])), r[5] ? h('span', { class: 'tag' }, r[5]) : null) : null;
    const chain = r => { const out = []; let p = r[6], g = 0; while (p && by.has(p) && g++ < 12) { out.unshift(p === '/' ? 'Главная' : by.get(p)[1]); p = by.get(p)[6]; } return out; };
    const arrow = () => { const a = ic('arrow'); a.classList.add('row-a'); return a; };
    const pages = n => n + ' ' + (n % 10 === 1 && n % 100 !== 11 ? 'страница' : n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14) ? 'страницы' : 'страниц');
    const syncAll = () => { const on = secs.length > 0 && secs.every(r => open.has(r[0])); all.textContent = on ? 'Свернуть всё' : 'Развернуть всё'; all.dataset.on = on ? '1' : ''; };

    // Узел дерева. Раздел раскрывается нажатием на строку, карандаш открывает страницу самого раздела; страница без вложенных открывается сразу.
    const node = (r, force) => {
      const ks = kids.get(r[0]) || [], home = r[0] === '/', has = ks.length > 0 && !home;
      const wrap = h('div', { class: 'tn' + (home ? ' tn-home' : has ? ' tn-sec' : '') });
      wrap.dataset.p = r[0];
      // Адрес вложенной страницы: часть родителя на телефоне сворачивается в «…», вложенность и так видна по отступу.
      const par = r[6] && r[6] !== '/' && r[0].startsWith(r[6]) ? r[6].slice(0, -1) : '';
      const addr = par ? h('small', { class: 'mono', title: r[0] }, h('span', { class: 'tn-pp' }, par), h('span', { class: 'tn-pe', 'aria-hidden': 'true' }, '…'), r[0].slice(par.length)) : h('small', { class: 'mono' }, r[0]);
      const text = h('span', { class: 'row-t' }, h('b', null, r[1]), addr, tags(r));
      if (!has) {
        wrap.append(h('a', { class: 'tn-r tn-a', href: href(r) }, h('span', { class: 'tn-i' }, ic(home ? 'home' : 'page')), text, arrow()));
        if (home && ks.length) wrap.append(h('p', { class: 'tn-l' }, 'Разделы сайта'), h('div', { class: 'tn-k' }, ks.map(k => node(k, force))));
        return wrap;
      }
      let box = null;
      const btn = h('button', { class: 'tn-a tn-t', type: 'button' }, h('span', { class: 'tn-i' }, ic('chev')), text,
        h('span', { class: 'tn-n', title: 'Вложенных страниц: ' + r[8] }, String(r[8])));
      const set = on => {
        if (on && !box) { box = h('div', { class: 'tn-k' }, ks.map(k => node(k, force))); wrap.append(box); }
        if (!on && box) { box.remove(); box = null; }
        btn.setAttribute('aria-expanded', String(on));
        btn.title = on ? 'Свернуть раздел' : 'Показать вложенные страницы';
        wrap.classList.toggle('is-open', on);
      };
      btn.addEventListener('click', () => { const on = !box; if (!force) { if (on) open.add(r[0]); else open.delete(r[0]); keep(); syncAll(); } set(on); });
      wrap.append(h('div', { class: 'tn-r' }, btn, h('a', { class: 'ib tn-e', href: href(r), 'aria-label': 'Изменить страницу «' + r[1] + '»', title: 'Изменить страницу раздела' }, ic('edit'))));
      set(force || open.has(r[0]));
      return wrap;
    };

    const draw = () => {
      const needle = q.value.trim().toLowerCase();
      const flat = needle !== '' || f.value !== '';
      list.className = flat ? 'rows' : 'tree';
      if (!flat) {
        more.hidden = true;
        const sec = s.value && by.has(s.value) ? by.get(s.value) : null;
        all.hidden = !!sec;
        if (sec) {
          cnt.textContent = 'Главная › ' + sec[1] + ': ' + pages(sec[8] + 1);
          list.replaceChildren(node(sec, true));
        } else {
          cnt.textContent = 'Всего ' + pages(P.rows.length) + ': главная, ' + (kids.get('/') || []).length + ' на первом уровне, остальные вложены в разделы';
          syncAll();
          list.replaceChildren(node(by.get('/'), false));
        }
        return;
      }
      all.hidden = true;
      const rows = P.rows.filter(r => (!s.value || r[3] === s.value) && (!f.value || r[4].includes(f.value)) && (!needle || (r[0] + ' ' + r[1] + ' ' + r[2]).toLowerCase().includes(needle)));
      cnt.textContent = 'Найдено: ' + rows.length + (rows.length > shown ? ', показано ' + shown : '');
      list.replaceChildren(...rows.slice(0, shown).map(r => h('a', { class: 'row', href: href(r) },
        h('span', { class: 'row-t' }, r[0] !== '/' ? h('small', { class: 'tn-c' }, chain(r).join(' › ')) : null, h('b', null, r[1]), h('small', { class: 'mono' }, r[0]), tags(r)), arrow())));
      if (!rows.length) list.append(h('p', { class: 'sub' }, 'Ничего не нашлось. Попробуйте другое слово или сбросьте отбор.'));
      more.hidden = rows.length <= shown;
    };
    all.addEventListener('click', () => { if (all.dataset.on) open.clear(); else secs.forEach(r => open.add(r[0])); keep(); draw(); });
    [q, s, f].forEach(el => el.addEventListener('input', () => { shown = 60; draw(); }));
    more.addEventListener('click', () => { shown += 120; draw(); });
    // Переход из редактора «Показать в структуре сайта»: раскрыть родителей страницы и подсветить её.
    const at = list.dataset.at;
    if (at && by.has(at)) { let p = by.get(at)[6], g = 0; while (p && p !== '/' && by.has(p) && g++ < 12) { open.add(p); p = by.get(p)[6]; } keep(); }
    draw();
    if (at && by.has(at)) {
      const el = [...list.querySelectorAll('.tn')].find(n => n.dataset.p === at);
      if (el) { el.classList.add('is-at'); el.scrollIntoView({ block: 'center' }); }
    }
  }

  function metaTable(M) {
    ctx.L.tpl = M.tpl;
    const q = $('#mt-q'), f = $('#mt-f'), sec = $('#mt-s'), list = $('#mt-l'), more = $('#mt-m'), cnt = $('#mt-n');
    let shown = 40;
    const len = s => [...resolve(plain(s))].length;
    const bad = r => { const t = len(r[5]), d = len(r[6]); return t > 75 || t < 25 || d === 0 || d > 200 || d < 70; };
    const row = r => {
      const tEl = h('b'), dEl = h('small'), tags = h('span', { class: 'mt-x' });
      const upd = () => {
        const t = len(r[5]), d = len(r[6]);
        tEl.textContent = resolve(plain(r[5])); dEl.textContent = resolve(plain(r[6])) || 'Описания нет';
        tags.replaceChildren(h('span', { class: 'tag ' + (t > 75 || t < 25 ? 'tag-warn' : 'tag-ok') }, 'T ' + t), h('span', { class: 'tag ' + (d === 0 ? 'tag-err' : d > 200 || d < 70 ? 'tag-warn' : 'tag-ok') }, 'D ' + d), ...(r[8] ? [h('span', { class: 'tag' }, 'noindex')] : []));
      };
      upd();
      const body = h('div', { class: 'mt-f' });
      const det = h('details', { class: 'mt-r' }, h('summary', null, h('span', { class: 'mt-s' }, r[7] ? h('small', { class: 'tn-c' }, r[7]) : null, tEl, h('small', { class: 'mono' }, r[0]), dEl), tags), body);
      det.addEventListener('toggle', () => {
        if (!det.open || body.childNodes.length) return;
        const o = { t: r[2], d: r[3], h1: r[4] };
        const save = h('button', { class: 'btn btn-a btn-s', type: 'button' }, ic('check'), 'Сохранить');
        save.addEventListener('click', async () => {
          save.disabled = true;
          const res = await api('page.save', { path: r[0], f: o });
          save.disabled = false;
          if (!res.ok) { toast(res.error || 'Не удалось сохранить.', true); return; }
          r[2] = o.t; r[3] = o.d; r[4] = o.h1; r[5] = res.t || r[5]; r[6] = res.d || '';
          upd();
          toast('Сохранено. Страница на сайте уже обновилась.');
        });
        if (r[9]) body.append(h('p', { class: 'sub' }, 'Главный запрос: ', h('b', null, r[9])));
        body.append(
          fText(o, 't', 'Title', { count: [45, 65], ph: r[2] ? '' : r[5], hint: r[2] ? '' : 'Сейчас подставляется автоматически.' }),
          fText(o, 'd', 'Description', { area: true, rows: 3, count: [120, 160], ph: r[3] ? '' : r[6], hint: r[3] ? '' : 'Сейчас берётся вводный абзац страницы.' }),
          fText(o, 'h1', 'Заголовок H1', {}),
          h('div', { class: 'btns' }, save, h('a', { class: 'btn btn-o btn-s', href: '/admin/?p=page&tab=seo&path=' + encodeURIComponent(r[0]) }, 'Все SEO-настройки страницы')));
      });
      return det;
    };
    const draw = () => {
      const needle = q.value.trim().toLowerCase();
      const rows = M.rows.filter(r => (!sec.value || r[10] === sec.value) && (!needle || (r[0] + ' ' + r[1] + ' ' + r[5] + ' ' + r[4]).toLowerCase().includes(needle)) && (f.value === '' || (f.value === 'bad' && bad(r)) || (f.value === 'auto' && !r[2]) || (f.value === 'nod' && !r[3])));
      cnt.textContent = 'Показано: ' + Math.min(shown, rows.length) + ' из ' + rows.length;
      list.replaceChildren(...rows.slice(0, shown).map(row));
      if (!rows.length) list.append(h('p', { class: 'sub' }, 'Таких страниц нет.'));
      more.hidden = rows.length <= shown;
    };
    [q, f, sec].forEach(el => el.addEventListener('input', () => { shown = 40; draw(); }));
    more.addEventListener('click', () => { shown += 80; draw(); });
    draw();
  }

  // ───────────────────────── Меню и подвал ─────────────────────────

  function menuEditor(M) {
    ctx.L.pages = M.pages;
    let dirty = false;
    ctx.mark = () => { dirty = true; };
    const st = { menu: M.menu.map(m => [m[0], m[1], (m[2] || []).map(x => [x[0], x[1], x[2] || ''])]), footer: Object.keys(M.footer).map(k => [k, M.footer[k].slice()]) };
    const root = $('#menu-ed');
    document.body.append(h('datalist', { id: 'dl-pages' }, M.pages.map(p => h('option', { value: p[0] }, p[1]))));
    const section = (arr, title, sub, make, fields, addText) => {
      const box = h('div', { class: 'rws' }), open = new WeakSet();
      const draw = () => box.replaceChildren(...arr.map((it, n) => {
        const move = d => { [arr[n], arr[n + d]] = [arr[n + d], arr[n]]; ctx.mark(); draw(); };
        const name = h('span', null, it[0] || 'Без названия');
        const body = h('div', { class: 'blk-b' }, fields(it));
        body.addEventListener('input', () => { name.textContent = it[0] || 'Без названия'; });
        const det = h('details', { class: 'blk', open: open.has(it) }, h('summary', null, h('span', { class: 'blk-t' }, name),
          h('span', { class: 'blk-c' }, ib('up', 'Выше', () => move(-1), n === 0), ib('down', 'Ниже', () => move(1), n === arr.length - 1), ib('trash', 'Удалить', () => confirmBox('Удалить «' + (it[0] || 'пункт') + '»?', 'Удалить').then(ok => { if (ok) { arr.splice(n, 1); ctx.mark(); draw(); } })))), body);
        det.addEventListener('toggle', () => { if (det.open) open.add(it); else open.delete(it); });
        return det;
      }));
      draw();
      return h('section', { class: 'card' }, h('h2', null, title), h('p', { class: 'sub' }, sub), box,
        h('button', { class: 'btn btn-o btn-s add', type: 'button', onclick: () => { const it = make(); arr.push(it); open.add(it); ctx.mark(); draw(); } }, ic('plus'), addText));
    };
    const save = h('button', { class: 'btn btn-a', type: 'button' }, ic('check'), 'Сохранить');
    save.addEventListener('click', async () => {
      save.disabled = true;
      const r = await api('settings.save&t=menu', { menu: st.menu, footer: st.footer });
      save.disabled = false;
      if (!r.ok) { toast(r.error || 'Не удалось сохранить.', true); return; }
      dirty = false;
      toast('Сохранено. Меню на сайте уже обновилось.');
    });
    root.replaceChildren(
      section(st.menu, 'Меню в шапке', 'Пункты первого уровня и выпадающие списки. Пункт, страницы которого нет на сайте, не показывается.', () => ['', '', []],
        it => [fText(it, 0, 'Название пункта'), fPage(it, 1, 'Страница'), fRows(it, 2, 'Выпадающий список', [[0, 'Название'], [1, 'Страница', 'page'], [2, 'Подпись мелким шрифтом']], { add: 'Добавить подпункт' })], 'Добавить пункт меню'),
      section(st.footer, 'Колонки в подвале', 'Заголовок колонки и страницы в ней. Названия ссылок берутся из самих страниц.', () => ['', []],
        it => [fText(it, 0, 'Заголовок колонки'), fPages(it, 1, 'Страницы')], 'Добавить колонку'),
      h('div', { class: 'save' }, save));
    addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  }

  // ───────────────────────── Заявки ─────────────────────────

  $$('[data-lead]').forEach(card => {
    const id = card.dataset.lead, sel = $('[data-lead-s]', card), note = $('[data-lead-c]', card);
    sel.addEventListener('change', async () => {
      const r = await api('leads.set', { id, s: sel.value });
      if (!r.ok) { toast(r.error || 'Не удалось сохранить статус.', true); return; }
      card.className = 'lead lead-' + (sel.value || 'new');
      toast('Статус сохранён.');
    });
    note.addEventListener('change', async () => {
      const r = await api('leads.set', { id, c: note.value });
      toast(r.ok ? 'Заметка сохранена.' : (r.error || 'Не удалось сохранить заметку.'), !r.ok);
    });
  });

  // ───────────────────────── Загрузка фото ─────────────────────────

  /** Большой снимок уменьшается в браузере до 2000 px и становится JPEG: так он проходит ограничение хостинга на размер файла. */
  function shrink(file) {
    return new Promise(res => {
      if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { res(file); return; }
      const img = new Image(), url = URL.createObjectURL(file);
      img.onload = () => {
        URL.revokeObjectURL(url);
        const max = 2000, k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
        if (k === 1 && file.size < 1500000) { res(file); return; }
        const c = h('canvas', { width: Math.round(img.naturalWidth * k), height: Math.round(img.naturalHeight * k) });
        const g = c.getContext('2d');
        g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
        g.drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(b => res(b ? new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file), 'image/jpeg', 0.88);
      };
      img.onerror = () => { URL.revokeObjectURL(url); res(file); };
      img.src = url;
    });
  }
  const up = $('#media-up');
  // Выбранные снимки показываем словами: сама кнопка выбора файла скрыта, зона целиком нажимается.
  if (up) {
    const inp = up.elements['photo[]'], dt = $('[data-drop-t]', up), ds = $('[data-drop-s]', up), t0 = dt.textContent, s0 = ds.textContent;
    inp.addEventListener('change', () => {
      const n = inp.files.length;
      dt.textContent = n ? 'Выбрано: ' + n : t0;
      ds.textContent = n ? [...inp.files].slice(0, 3).map(f => f.name).join(', ') + (n > 3 ? ' и ещё ' + (n - 3) : '') : s0;
      inp.closest('.drop').classList.toggle('is-set', n > 0);
    });
  }
  if (up) up.addEventListener('submit', async e => {
    e.preventDefault();
    const files = [...up.elements['photo[]'].files], st = $('#media-st'), btn = $('button[type=submit]', up);
    if (!files.length) return;
    btn.disabled = true;
    const done = [], errs = [];
    for (let i = 0; i < files.length; i++) {
      st.textContent = 'Загружаю ' + (i + 1) + ' из ' + files.length + '…';
      const fd = new FormData();
      fd.append('_csrf', csrf);
      fd.append('name', up.elements.name.value + (files.length > 1 && up.elements.name.value ? ' ' + (i + 1) : ''));
      fd.append('photo[]', await shrink(files[i]));
      const r = await api('media.upload', fd, true);
      if (r.ok) done.push(...(r.names || [])); else errs.push(files[i].name + ': ' + (r.error || 'не загрузилось'));
    }
    btn.disabled = false;
    if (errs.length) { st.textContent = errs.join('; '); toast('Часть снимков не загрузилась.', true); if (done.length) setTimeout(() => location.reload(), 2500); return; }
    st.textContent = 'Готово.';
    location.reload();
  });

  // ───────────────────────── Новая страница: адрес из заголовка ─────────────────────────

  const npH = $('#np-h1'), npP = $('#np-path');
  if (npH && npP) {
    const MAP = { а: 'a', б: 'b', в: 'v', г: 'g', д: 'd', е: 'e', ё: 'e', ж: 'zh', з: 'z', и: 'i', й: 'y', к: 'k', л: 'l', м: 'm', н: 'n', о: 'o', п: 'p', р: 'r', с: 's', т: 't', у: 'u', ф: 'f', х: 'h', ц: 'c', ч: 'ch', ш: 'sh', щ: 'sch', ъ: '', ы: 'y', ь: '', э: 'e', ю: 'yu', я: 'ya' };
    const kindSel = $('select[name=kind]');
    let manual = npP.value !== '';
    const make = () => {
      if (manual) return;
      const slug = [...npH.value.toLowerCase()].map(c => (c in MAP ? MAP[c] : c)).join('').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 70);
      const pre = { service: '/uslugi/', article: '/blog/', city: '/goroda/', info: '/' }[kindSel.value] || '/';
      npP.value = slug ? pre + slug + '/' : '';
    };
    npH.addEventListener('input', make);
    kindSel.addEventListener('change', make);
    npP.addEventListener('input', () => { manual = npP.value !== ''; });
  }

  // ───────────────────────── Запуск ─────────────────────────

  // На телефоне вкладки раздела листаются вбок: текущую ставим в середину, чтобы было видно, где вы.
  $$('.tabs-h').forEach(n => {
    const c = n.querySelector('.is-cur');
    if (c && n.scrollWidth > n.clientWidth) n.scrollLeft += c.getBoundingClientRect().left - n.getBoundingClientRect().left - (n.clientWidth - c.offsetWidth) / 2;
  });

  try {
    const pd = data('pages-data'); if (pd) pageList(pd);
    const ed = data('page-data'); if (ed) editor(ed);
    const md = data('meta-data'); if (md) metaTable(md);
    const mn = data('menu-data'); if (mn) menuEditor(mn);
  } catch (e) {
    console.error(e);
    toast('Страница админки открылась с ошибкой. Обновите её; если не поможет, сообщите разработчику: ' + e.message, true);
  }
})();
