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
        var note = dlg.querySelector('input[name=note]'), from = opener.getAttribute('data-note');
        var text = from === 'pick' ? pk.note : from === 'calc' ? calcNote : '';
        if (note && text) note.value = text; // выбор из калькулятора уходит менеджеру вместе с заявкой
        var lf = dlg.querySelector('[data-lead]');
        if (lf) lf.foForm = opener.getAttribute('data-form') || ''; // название формы для CRM: с какой кнопки открыли окно
        var f = dlg.querySelector('input[name=name]'); if (f) f.focus();
      }
      else if (dlg) { d.getElementById('zayavka') && d.getElementById('zayavka').scrollIntoView(); }
      return;
    }
    var fh = t.closest('.ft-acc .ft-h');
    if (fh) { ftToggle(fh); return; }
    var again = t.closest('[data-again]');
    if (again) { var af = again.closest('form'); leadAgain(af); af.elements.name.focus(); return; }
    if (t.closest('[data-close]')) { var dl = t.closest('dialog'); if (dl) dl.close(); return; }
    if (t.tagName === 'DIALOG') { // клик по затемнению
      var r = t.getBoundingClientRect();
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) t.close();
    }
  }, true);

  // ── iPhone ──
  // Возврат «назад» в Safari достаёт страницу из памяти в том виде, в каком её оставили: закрываем меню.
  window.addEventListener('pageshow', function (e) { if (e.persisted) closeNav(); });
  // Пока человек печатает, нижняя панель убрана (класс kb на html, см. main.css): не всплывает над клавиатурой.
  var kbT;
  function isField(el) { return !!(el && el.matches && el.matches('input:not([type=checkbox]):not([type=radio]):not([type=range]),textarea')); }
  d.addEventListener('focusin', function (e) { if (isField(e.target)) { clearTimeout(kbT); d.documentElement.classList.add('kb'); } });
  d.addEventListener('focusout', function (e) {
    if (!isField(e.target)) return;
    clearTimeout(kbT);
    kbT = setTimeout(function () { if (!isField(d.activeElement)) d.documentElement.classList.remove('kb'); }, 120);
  });
  // Без обработчика касания Safari на iPhone не показывает :active у ссылок и кнопок.
  d.addEventListener('touchstart', function () {}, { passive: true });

  d.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeNav();
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('.ft-acc .ft-h')) { e.preventDefault(); ftToggle(e.target); }
    // Клавиша ввода в поле имени подписана «Далее»: пока номер не набран, ведёт к телефону, а не отправляет форму с ошибкой.
    if (e.key === 'Enter' && !e.isComposing && e.target.matches && e.target.matches('[data-lead] input[name=name]')) {
      var ph = e.target.form.elements.phone;
      if (ph && ph.value.replace(/\D/g, '').length < 10) { e.preventDefault(); ph.focus(); }
    }
  });

  // ── Подвал на телефоне: разделы ссылок раскрываются по нажатию. Без скрипта все ссылки видны ──
  var mqFt = window.matchMedia ? window.matchMedia('(max-width:760px)') : null;
  function ftAcc() {
    var ft = d.querySelector('.ftr'), on = !!(mqFt && mqFt.matches);
    if (!ft) return;
    ft.classList.toggle('ft-acc', on);
    [].forEach.call(ft.querySelectorAll('.ft-h'), function (h) {
      if (on) { h.setAttribute('role', 'button'); h.setAttribute('tabindex', '0'); h.setAttribute('aria-expanded', h.parentNode.classList.contains('open') ? 'true' : 'false'); }
      else { h.removeAttribute('role'); h.removeAttribute('tabindex'); h.removeAttribute('aria-expanded'); }
    });
  }
  function ftToggle(h) { h.setAttribute('aria-expanded', h.parentNode.classList.toggle('open') ? 'true' : 'false'); }
  if (mqFt) { if (mqFt.addEventListener) mqFt.addEventListener('change', ftAcc); else if (mqFt.addListener) mqFt.addListener(ftAcc); }

  // ── Телефон: «+7 (» стоит перед полем, в самом поле только 10 цифр номера ──
  // Номер целиком (вставка, автозаполнение из контактов: «+7 701 …», «8 701 …», «7701…») теряет код страны,
  // поэтому «+7» не задваивается. Цифры после кода страны: 6, 7 у Казахстана, 3, 4, 8, 9 у России.
  function telParse(v) {
    var n = v.replace(/\D/g, '');
    var cut = /^\s*\+\s*7/.test(v) || n[0] === '8' || (n.length > 10 && n[0] === '7' && /[346789]/.test(n[1])) ? 1 : 0;
    return { n: n.slice(cut, cut + 10), cut: cut };
  }
  function telFmt(n) {
    var o = n.slice(0, 3);
    if (n.length > 3) o += ') ' + n.slice(3, 6);
    if (n.length > 6) o += '-' + n.slice(6, 8);
    if (n.length > 8) o += '-' + n.slice(8, 10);
    return o;
  }
  function telFix(t) {
    var v = t.value, p = telParse(v), o = telFmt(p.n), pos = null;
    if (o === v) return p.n;
    try { pos = t.selectionStart; } catch (err) {}
    t.value = o;
    if (pos !== null && pos < v.length && d.activeElement === t) { // правка в середине: курсор остаётся у своей цифры
      var k = Math.max(0, v.slice(0, pos).replace(/\D/g, '').length - p.cut), i = 0;
      for (; i < o.length && k > 0; i++) if (/\d/.test(o.charAt(i))) k--;
      try { t.setSelectionRange(i, i); } catch (err) {}
    }
    return p.n;
  }
  function telBad(t, on) {
    if (on) t.setAttribute('aria-invalid', 'true'); else t.removeAttribute('aria-invalid');
    var w = t.closest('.tel'); if (w) w.classList.toggle('bad', on);
  }
  d.addEventListener('input', function (e) {
    var t = e.target;
    if (t.matches && t.matches('input[type=tel]')) { telFix(t); telBad(t, false); }
    else if (t.removeAttribute && t.hasAttribute('aria-invalid')) t.removeAttribute('aria-invalid');
    if (t.closest && t.closest('[data-calc]')) calc(t.closest('[data-calc]'));
  });
  // автозаполнение не всегда присылает input: поправить и при change, и при уходе из поля
  d.addEventListener('focusout', function (e) { if (e.target.matches && e.target.matches('input[type=tel]')) telFix(e.target); });
  d.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('input[type=tel]')) telFix(e.target);
    var c = e.target.closest && e.target.closest('[data-calc]');
    if (!c) return;
    if (e.target.name === 'type') { // подставить типовой размер
      c.querySelector('[name=w]').value = e.target.getAttribute('data-w');
      c.querySelector('[name=h]').value = e.target.getAttribute('data-h');
    }
    calc(c);
  });

  // ── Когда перезвоним: по графику из config.php (data-wh, с понедельника) в часах офиса (data-tz) ──
  var DAYS = ['в понедельник', 'во вторник', 'в среду', 'в четверг', 'в пятницу', 'в субботу', 'в воскресенье'];
  function callWhen(f, now) {
    var wh = (f.getAttribute('data-wh') || '').split(',');
    var t = new Date(now.getTime() + (+f.getAttribute('data-tz') || 0) * 3600000); // часы офиса лежат в полях UTC
    var day = (t.getUTCDay() + 6) % 7, min = t.getUTCHours() * 60 + t.getUTCMinutes(), s = span(day), i;
    function span(k) { var m = /^(\d+):(\d+)-(\d+):(\d+)$/.exec(wh[k] || ''); return m ? [m[1] * 60 + +m[2], m[3] * 60 + +m[4]] : null; }
    function hm(v) { return Math.floor(v / 60) + ':' + ('0' + v % 60).slice(-2); }
    if (s && min >= s[0] && min < s[1] - 30) return f.getAttribute('data-cb') || 'сегодня до ' + hm(s[1]); // за полчаса до закрытия уже не обещаем «сегодня»
    if (s && min < s[0]) return 'сегодня после ' + hm(s[0]);
    for (i = 1; i <= 7; i++) if ((s = span((day + i) % 7))) return (i === 1 ? 'завтра' : DAYS[(day + i) % 7]) + ' после ' + hm(s[0]);
    return 'в рабочее время';
  }
  // После отправки форма скрывается целиком, на её месте только текст: «Заявка отправлена», когда и на какой номер перезвоним
  function leadDone(f, digits, now) {
    var ok = f.querySelector('.lf-ok');
    if (!ok) return false;
    ok.querySelector('[data-when]').textContent = callWhen(f, now);
    ok.querySelector('[data-num]').textContent = '+7 (' + telFmt(digits);
    if (window.FO_PREVIEW && !ok.querySelector('.lf-ok-pv')) {
      var p = d.createElement('p'); p.className = 'lf-ok-s lf-ok-pv'; p.textContent = 'Это предпросмотр сайта: заявка никуда не отправлена.';
      ok.insertBefore(p, ok.querySelector('button'));
    }
    var bx = f.closest('dialog,.cb'); if (bx) bx.classList.add('sent'); // вокруг формы прячется и приглашение оставить телефон
    f.classList.add('sent'); ok.hidden = false; ok.focus(); // фокус уходит из поля: клавиатура телефона закрывается, блок виден
    return true;
  }
  function leadAgain(f) {
    var ok = f.querySelector('.lf-ok'), bx = f.closest('dialog,.cb');
    if (ok) ok.hidden = true;
    f.classList.remove('sent'); if (bx) bx.classList.remove('sent');
  }
  d.addEventListener('close', function (e) { // окно закрыли: при следующем открытии снова форма
    if (e.target.querySelectorAll) [].forEach.call(e.target.querySelectorAll('.lf.sent'), leadAgain);
  }, true);

  // ── Цель Яндекс Метрики: номер счётчика стоит в <html data-ym>, без счётчика ничего не происходит ──
  function goal(name) {
    var id = +d.documentElement.getAttribute('data-ym');
    if (id && typeof window.ym === 'function') { try { window.ym(id, 'reachGoal', name); } catch (err) {} }
  }

  // ── Откуда пришёл посетитель ──
  // Метки utm_* и адрес сайта, с которого человек попал к нам, запоминаются при заходе (на 30 дней, в памяти браузера)
  // и уходят в CRM вместе с заявкой, даже если форму отправили с другой страницы. Новый заход с метками заменяет прежние.
  var UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
  function srcRead() {
    try { var s = JSON.parse(localStorage.getItem('fo_src') || 'null'); return s && s.t && Date.now() - s.t < 30 * 864e5 ? s : null; } catch (err) { return null; }
  }
  function srcSave() {
    try {
      var q = new URLSearchParams(location.search), s = { t: Date.now() }, has = false, ref = d.referrer || '';
      UTM.forEach(function (k) { var v = (q.get(k) || '').slice(0, 200); if (v) { s[k] = v; has = true; } });
      if (ref && ref.indexOf(location.protocol + '//' + location.host + '/') !== 0) s.referrer = ref.slice(0, 500); // переход с другого сайта, а не со своей страницы
      if (has || (s.referrer && !srcRead())) localStorage.setItem('fo_src', JSON.stringify(s));
    } catch (err) {}
  }
  srcSave();

  // ── Отправка заявки ──
  var t0 = Date.now();
  d.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.matches('.calc-f')) { e.preventDefault(); return; }
    if (!f.matches('[data-lead]')) return;
    e.preventDefault();
    var msg = f.querySelector('.lf-msg'), name = f.elements.name, phone = f.elements.phone;
    var digits = telFix(phone);
    msg.className = 'lf-msg';
    if (!name.value.trim()) { name.setAttribute('aria-invalid', 'true'); msg.textContent = 'Укажите, как к вам обращаться.'; msg.classList.add('err'); name.focus(); return; }
    if (digits.length !== 10) { telBad(phone, true); msg.textContent = 'Проверьте номер телефона: после +7 нужно 10 цифр.'; msg.classList.add('err'); phone.focus(); return; }
    if (window.FO_PREVIEW) { f.reset(); leadDone(f, digits, new Date()); return; }
    var btn = f.querySelector('button[type=submit]');
    btn.disabled = true;
    var body = new FormData(f);
    body.set('phone', '+7' + digits);
    body.append('page', location.pathname);
    body.append('form', f.foForm || f.getAttribute('data-form') || '');
    body.append('url', location.href.slice(0, 1000)); // полный адрес с метками: по нему CRM определяет сайт и рекламу
    var src = srcRead() || {};
    UTM.concat('referrer').forEach(function (k) { if (src[k]) body.append(k, src[k]); });
    body.append('_t', String(t0));
    fetch(f.getAttribute('action'), { method: 'POST', body: body, headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok, j: j, date: r.headers.get('Date') }; }); })
      .then(function (r) {
        if (r.ok) {
          var now = new Date(r.date || NaN); // время сервера надёжнее часов на устройстве
          f.reset();
          goal('zayavka'); // сервер принял заявку
          if (!leadDone(f, digits, isNaN(now) ? new Date() : now)) { msg.textContent = r.j.message || 'Заявка отправлена. Перезвоним в рабочее время.'; msg.classList.add('ok'); }
        }
        else { msg.textContent = (r.j && r.j.error) || 'Не получилось отправить. Позвоните нам или напишите в WhatsApp.'; msg.classList.add('err'); }
      })
      .catch(function () { msg.textContent = 'Не получилось отправить. Позвоните нам или напишите в WhatsApp.'; msg.classList.add('err'); })
      .then(function () { btn.disabled = false; });
  });

  // ── Калькулятор ──
  function money(v) { return String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸'; }
  var calcNote = ''; // расчёт одной строкой: подставляется в комментарий заявки, когда окно открыто кнопкой калькулятора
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
    var sum = (type ? type.getAttribute('data-n') : '') + ', ' + w + '×' + h + ' см, '
      + prof.options[prof.selectedIndex].text + ', ' + glass.options[glass.selectedIndex].text.toLowerCase()
      + (extras.length ? ', дополнительно: ' + extras.join(', ') : '') + (ok ? '. Калькулятор показал от ' + money(rounded).replace(/ /g, ' ') + '.' : '.');
    var text = 'Здравствуйте! Прошу рассчитать: ' + sum;
    calcNote = sum.replace(/\.$/, '');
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

  window.FO_init = function () { var c = d.querySelector('[data-calc]'); if (c) calc(c); pick(); ftAcc(); t0 = Date.now(); };
  if (d.readyState !== 'loading') window.FO_init(); else d.addEventListener('DOMContentLoaded', window.FO_init);
})();
