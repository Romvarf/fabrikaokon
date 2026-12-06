/* «Фабрика окон»: меню, окно заявки, формы, калькуляторы. Без зависимостей. */
(function () {
  'use strict';
  var d = document;

  // ── Меню ──
  function closeNav() {
    var nav = d.getElementById('nav'), b = d.querySelector('.burger');
    if (nav) nav.classList.remove('open');
    if (b) b.setAttribute('aria-expanded', 'false');
    d.body.classList.remove('nav-open');
  }
  function isMobileNav() { return window.matchMedia('(max-width: 1200px)').matches; }

  d.addEventListener('click', function (e) {
    var t = e.target;
    var burger = t.closest('.burger');
    if (burger) {
      var nav = d.getElementById('nav');
      var open = !nav.classList.contains('open');
      var hdr = d.querySelector('.hdr');
      nav.style.setProperty('--nav-top', Math.max(0, hdr.getBoundingClientRect().bottom) + 'px');
      nav.classList.toggle('open', open);
      burger.setAttribute('aria-expanded', String(open));
      d.body.classList.toggle('nav-open', open);
      return;
    }
    var navA = t.closest('.nav-i.has > .nav-a');
    if (navA && isMobileNav()) {
      e.preventDefault();
      e.stopPropagation();
      navA.parentNode.classList.toggle('open');
      return;
    }
    if (t.closest('.nav a') && isMobileNav()) closeNav();
    if (t.classList && t.classList.contains('hdr') && d.body.classList.contains('nav-open')) { closeNav(); return; } // клик по затемнению под меню

    // ── Выбор конструкции и профиля ──
    var pt = t.closest('[data-pick-type]');
    if (pt) { pk.type = pt.getAttribute('data-pick-type'); pick(); return; }
    var ps = t.closest('[data-pick-sys]');
    if (ps) { pk.sys = +ps.getAttribute('data-pick-sys'); pick(); return; }

    // ── Окно заявки ──
    var opener = t.closest('[data-open]');
    if (opener) {
      var dlg = d.getElementById(opener.getAttribute('data-open'));
      if (dlg && dlg.showModal) {
        closeNav(); dlg.showModal();
        var note = dlg.querySelector('input[name=note]');
        if (note && opener.getAttribute('data-note') === 'pick' && pk.note) note.value = pk.note; // выбор из калькулятора уходит менеджеру вместе с заявкой
        var f = dlg.querySelector('input[name=name]'); if (f) f.focus();
      }
      else if (dlg) { d.getElementById('zayavka') && d.getElementById('zayavka').scrollIntoView(); }
      return;
    }
    if (t.closest('[data-close]')) { var dl = t.closest('dialog'); if (dl) dl.close(); return; }
    if (t.tagName === 'DIALOG') { // клик по затемнению
      var r = t.getBoundingClientRect();
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) t.close();
    }
  }, true);

  d.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeNav(); });

  // ── Маска телефона: +7 (___) ___-__-__ ──
  function fmtPhone(v) {
    var n = v.replace(/\D/g, '');
    if (n[0] === '8') n = '7' + n.slice(1);
    if (n[0] !== '7') n = '7' + n;
    n = n.slice(0, 11);
    var o = '+7';
    if (n.length > 1) o += ' (' + n.slice(1, 4);
    if (n.length >= 4) o += ') ' + n.slice(4, 7);
    if (n.length >= 7) o += '-' + n.slice(7, 9);
    if (n.length >= 9) o += '-' + n.slice(9, 11);
    return o;
  }
  d.addEventListener('input', function (e) {
    var t = e.target;
    if (t.matches && t.matches('input[type=tel]')) { t.value = t.value.replace(/\D/g, '').length ? fmtPhone(t.value) : ''; t.removeAttribute('aria-invalid'); }
    if (t.closest && t.closest('[data-calc]')) calc(t.closest('[data-calc]'));
  });
  d.addEventListener('change', function (e) {
    var c = e.target.closest && e.target.closest('[data-calc]');
    if (!c) return;
    if (e.target.name === 'type') { // подставить типовой размер
      c.querySelector('[name=w]').value = e.target.getAttribute('data-w');
      c.querySelector('[name=h]').value = e.target.getAttribute('data-h');
    }
    calc(c);
  });

  // ── Отправка заявки ──
  var t0 = Date.now();
  d.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.matches('.calc-f')) { e.preventDefault(); return; }
    if (!f.matches('[data-lead]')) return;
    e.preventDefault();
    var msg = f.querySelector('.lf-msg'), name = f.elements.name, phone = f.elements.phone;
    var digits = phone.value.replace(/\D/g, '');
    msg.className = 'lf-msg';
    if (!name.value.trim()) { name.setAttribute('aria-invalid', 'true'); msg.textContent = 'Укажите, как к вам обращаться.'; msg.classList.add('err'); name.focus(); return; }
    if (digits.length !== 11) { phone.setAttribute('aria-invalid', 'true'); msg.textContent = 'Проверьте номер телефона: нужно 11 цифр.'; msg.classList.add('err'); phone.focus(); return; }
    if (window.FO_PREVIEW) { msg.textContent = 'Это предпросмотр сайта: заявка не отправляется. На рабочем сайте форма уйдёт менеджеру.'; msg.classList.add('ok'); return; }
    var btn = f.querySelector('button[type=submit]');
    btn.disabled = true;
    var body = new FormData(f);
    body.append('page', location.pathname);
    body.append('_t', String(t0));
    fetch(f.getAttribute('action'), { method: 'POST', body: body, headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok, j: j }; }); })
      .then(function (r) {
        if (r.ok) { msg.textContent = r.j.message || 'Спасибо! Перезвоним в рабочее время.'; msg.classList.add('ok'); f.reset(); }
        else { msg.textContent = (r.j && r.j.error) || 'Не получилось отправить. Позвоните нам или напишите в WhatsApp.'; msg.classList.add('err'); }
      })
      .catch(function () { msg.textContent = 'Не получилось отправить. Позвоните нам или напишите в WhatsApp.'; msg.classList.add('err'); })
      .then(function () { btn.disabled = false; });
  });

  // ── Калькулятор ──
  function money(v) { return String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸'; }
  function calc(c) {
    var cfg; try { cfg = JSON.parse(c.getAttribute('data-calc')); } catch (e) { return; }
    var f = c.querySelector('form');
    var type = f.querySelector('[name=type]:checked');
    var w = Math.min(600, Math.max(0, parseFloat(f.elements.w.value) || 0));
    var h = Math.min(300, Math.max(0, parseFloat(f.elements.h.value) || 0));
    var area = w * h / 10000;
    var prof = f.elements.profile, glass = f.elements.glass;
    var rate = cfg.rates[prof.value] || 0;
    var total = area * rate * parseFloat(glass.value);
    if (f.elements.install.checked) total += cfg.install;
    var ok = w >= 40 && h >= 40;
    var rounded = Math.round(total / 500) * 500;
    c.querySelector('[data-out=price]').textContent = ok ? money(rounded) : '—';
    c.querySelector('[data-out=area]').textContent = ok ? 'Площадь изделия ' + area.toFixed(2).replace('.', ',') + ' м² · ' + money(rate) + ' за м²' : 'Укажите ширину и высоту от 40 см';
    var extras = ['install', 'sill', 'slopes', 'net'].filter(function (k) { return f.elements[k].checked; })
      .map(function (k) { return { install: 'монтаж', sill: 'подоконник', slopes: 'откосы', net: 'москитная сетка' }[k]; });
    var text = 'Здравствуйте! Прошу рассчитать: ' + (type ? type.getAttribute('data-n') : '') + ', ' + w + '×' + h + ' см, '
      + prof.options[prof.selectedIndex].text + ', ' + glass.options[glass.selectedIndex].text.toLowerCase()
      + (extras.length ? ', дополнительно: ' + extras.join(', ') : '') + (ok ? '. Калькулятор показал от ' + money(rounded).replace(/ /g, ' ') + '.' : '.');
    c.querySelector('[data-out=wa]').setAttribute('href', 'https://wa.me/' + cfg.wa + '?text=' + encodeURIComponent(text));
  }
  // ── Калькулятор первого экрана и выбор профиля ──
  // Данные лежат в атрибуте data-pick (см. pick_html() в src/render.php). Формула та же, что в pick_from().
  var pk = { type: 'w2', sys: 0, note: '' };
  function nb(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00A0'); }
  function each(sel, fn) { Array.prototype.forEach.call(d.querySelectorAll(sel), fn); }
  function pick() {
    var root = d.querySelector('[data-pick]'), D;
    if (!root) return;
    try { D = JSON.parse(root.getAttribute('data-pick')); } catch (e) { return; }
    var T = D.types[pk.type] || D.types.w2, S = D.sys[pk.sys] || D.sys[0];
    var from = function (area) { return Math.round(area * S[1] / 1000) * 1000; };
    var out = { total: nb(from(T[2])), desc: T[0] + ' · ' + T[1] + ' · ' + S[0], sysName: S[0], sysDepth: S[2], sysGlass: S[3], sysWho: S[4], sysPrice: nb(S[1]), sysRate: nb(S[1]) + '\u00A0₸' };
    each('[data-pick-type]', function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-pick-type') === pk.type)); });
    each('[data-pick-sys]', function (b) { b.setAttribute('aria-pressed', String(+b.getAttribute('data-pick-sys') === pk.sys)); });
    each('[data-out]', function (el) { var k = el.getAttribute('data-out'); if (out.hasOwnProperty(k)) el.textContent = out[k]; });
    each('[data-price-area]', function (el) { el.textContent = nb(from(parseFloat(el.getAttribute('data-price-area')))); });
    each('[data-out-href]', function (a) { if (S[5]) a.setAttribute('href', S[5]); });
    pk.note = d.querySelector('[data-pick-type]')
      ? T[0] + ', ' + T[1] + ', профиль ' + S[0] + '. Калькулятор показал от ' + nb(from(T[2])) + ' ₸'
      : 'Профиль ' + S[0] + ', от ' + nb(S[1]) + ' ₸ за м²';
  }

  window.FO_init = function () { var c = d.querySelector('[data-calc]'); if (c) calc(c); pick(); t0 = Date.now(); };
  if (d.readyState !== 'loading') window.FO_init(); else d.addEventListener('DOMContentLoaded', window.FO_init);
})();
