/* Shokeru — single-page checkout (same flow as the other stores of the group: shoker.in.ua /
   secured.in.ua). The form only collects the data; this script drives the stock endpoints in a
   fetch chain: guest/save (shipping_address=1) or payment_address/save + shipping_address/save
   -> GET shipping_method -> shipping_method/save -> GET payment_method -> payment_method/save
   -> GET confirm (creates the order) -> POST extension/payment/cod/confirm -> success.
   З 2026-12-13 (як autochemicals): лише Нова Пошта (відділення / поштомат) + накладений платіж;
   помилки — лише після взаємодії з полем або на «Підтвердити» (усі разом, фокус на першу),
   кнопка не блокується; гість оформлює без реєстрації; плашка «увійдіть / створіть кабінет»
   (account/checkout_auth) — внизу файлу.
   No jQuery. Loaded only on checkout/checkout (document->addScript). */
(function () {
  'use strict';

  // Phone mask (intl-tel-input) normally comes globally from the header; if this page has none,
  // load the theme copy on demand so the checkout phone field still gets the country picker.
  function ensurePhone() {
    if (window.shokeruPhone || window.intlTelInput || document.querySelector('script[src*="/js/phone.js"]')) return;
    if (!document.querySelector('[data-phone-input]')) return;

    var base = 'catalog/view/theme/shokeru/';
    var css = document.createElement('link');
    css.rel = 'stylesheet';
    css.href = base + 'vendor/intlTelInput.css';
    document.head.appendChild(css);

    function load(src, done) {
      var s = document.createElement('script');
      s.src = src;
      s.onload = done;
      document.head.appendChild(s);
    }

    load(base + 'vendor/intlTelInput.min.js', function () {
      load(base + 'js/phone.js', function () {
        // phone.js initialises on DOMContentLoaded, which has already fired here
        if (window.shokeruPhone && window.shokeruPhone.init) window.shokeruPhone.init(document);
      });
    });
  }

  function phoneValue(input) {
    if (!input) return '';
    if (window.shokeruPhone && window.shokeruPhone.value) return window.shokeruPhone.value(input);
    return input.value;
  }

  function toast(message, type) {
    if (message && typeof window.shokeruToast === 'function') window.shokeruToast(message, type || 'info');
  }

  // ім'я/прізвище: літери (укр/рос/лат) з апострофом, дефісом і пробілом — «Мар'яна», «Анна-Марія», «Ґудзь»
  var NAME_RE = /^[A-Za-zА-ЯЁІЇЄҐа-яёіїєґ][A-Za-zА-ЯЁІЇЄҐа-яёіїєґ'’ʼ`\- ]{0,30}[A-Za-zА-ЯЁІЇЄҐа-яёіїєґ]$/;
  var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

  function init() {
    var form = document.querySelector('[data-checkout-form]');
    if (!form) return;

    ensurePhone();

    var configNode = form.querySelector('[data-checkout-config]');
    var config = {};

    try { config = JSON.parse(configNode ? configNode.textContent : '{}'); } catch (e) { config = {}; }

    var logged = !!config.logged;
    var shippingRequired = !!config.shippingRequired;
    var destinationTypes = config.destinationTypes || {};
    var text = config.text || {};
    var successUrl = config.success || '';

    var base = (form.getAttribute('data-base') || '').replace(/\/?$/, '/');
    var errorBox = form.querySelector('[data-checkout-error]');
    var submitBtn = form.querySelector('[data-checkout-submit]');
    var shippingSelect = form.querySelector('[data-shipping-select]');
    var destinationBlocks = form.querySelectorAll('[data-destination-block]');
    var cityField = form.querySelector('[data-city]');
    var destField = form.querySelector('[data-destination]');
    var destLabel = form.querySelector('[data-destination-label]');
    var loader = document.querySelector('[data-checkout-loader]');

    // "Sign in" opens the theme login popup when it is on the page
    var loginLink = form.querySelector('[data-co-login]');
    if (loginLink) {
      loginLink.addEventListener('click', function (event) {
        var popup = document.querySelector('.userPopup');
        if (!popup) return;
        event.preventDefault();
        popup.classList.add('active');
      });
    }

    function url(route) {
      return base + 'index.php?route=' + route;
    }

    function value(name) {
      // radios (payment_method) -> the checked one; everything else -> the field itself
      var field = form.querySelector('[name="' + name + '"]:checked') || form.querySelector('[name="' + name + '"]');
      if (field && field.hasAttribute('data-phone-input')) return phoneValue(field).trim();
      return field ? field.value.trim() : '';
    }

    function selectedShipping() {
      if (!shippingSelect) return null;

      var option = shippingSelect.options[shippingSelect.selectedIndex];
      if (!option) return null;

      return { code: option.getAttribute('data-code'), receive: option.getAttribute('data-receive'), title: option.textContent.trim() };
    }

    function holder(field) {
      return field.closest('.checkout-field') || field.closest('label') || field.parentNode;
    }

    // поле в обгортці (маска телефону, підказки міста/відділення): текст помилки — одразу під обгорткою
    function anchor(field) {
      return field.closest('.iti, .co-suggest') || field;
    }

    function clearErrors() {
      if (errorBox) {
        errorBox.hidden = true;
        errorBox.textContent = '';
      }

      form.querySelectorAll('.has-error').forEach(function (el) { el.classList.remove('has-error'); });
      form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); el.removeAttribute('aria-invalid'); });
      form.querySelectorAll('.co-field-error').forEach(function (el) { el.remove(); });
    }

    // Помилка під конкретним полем: червона рамка + текст під полем (зникає, щойно поле виправлене)
    function markField(field, message) {
      if (!field) return;

      var box = holder(field);
      box.classList.add('has-error');
      field.classList.add('is-invalid');
      field.setAttribute('aria-invalid', 'true');

      var note = box.querySelector('.co-field-error');
      if (!note) {
        note = document.createElement('p');
        note.className = 'co-field-error';
        note.setAttribute('role', 'alert');
        var at = anchor(field);
        at.parentNode.insertBefore(note, at.nextSibling);
      }
      note.textContent = message || '';
    }

    function unmarkField(field) {
      if (!field) return;
      var box = holder(field);
      box.classList.remove('has-error');
      field.classList.remove('is-invalid');
      field.removeAttribute('aria-invalid');
      var note = box.querySelector('.co-field-error');
      if (note) note.remove();
    }

    // Текст помилки поля або '' — ті самі правила, що й на сервері (checkout/guest)
    function fieldError(field) {
      if (!field) return '';

      var name = field.getAttribute('name');
      var raw = name === 'telephone' ? phoneValue(field).trim() : field.value.trim();
      var msg = field.getAttribute('data-required') || text.failed || '';

      if (name === 'firstname') return NAME_RE.test(raw) ? '' : msg;
      // прізвище й пошта необов'язкові — перевіряємо, лише якщо вписані
      if (name === 'lastname') return !raw || NAME_RE.test(raw) ? '' : msg;
      if (name === 'email') return !raw || field.readOnly || EMAIL_RE.test(raw) ? '' : msg;

      if (name === 'telephone') {
        var valid = window.shokeruPhone && window.shokeruPhone.isValid ? window.shokeruPhone.isValid(field) : null;
        var digits = raw.replace(/\D/g, '');
        return (valid === null ? digits.length >= 10 && digits.length <= 15 : valid) ? '' : msg;
      }

      if (field === cityField) return raw.length >= 2 ? '' : (text.city || msg);

      if (field === destField) {
        var shipping = selectedShipping();
        var type = (shipping && destinationTypes[shipping.receive]) || destinationTypes.branch || {};
        return raw.length >= 3 ? '' : (type.error || msg);
      }

      return '';
    }

    function checkField(field, show) {
      var message = fieldError(field);
      if (!message) unmarkField(field);
      else if (show || field.getAttribute('data-touched')) markField(field, message);
      return message;
    }

    // поля, що перевіряються (місто й відділення — лише коли потрібна доставка)
    function fields() {
      var list = ['firstname', 'lastname', 'telephone', 'email'].map(function (name) {
        return form.querySelector('[name="' + name + '"]');
      });
      if (shippingRequired && shippingSelect) list.push(cityField, destField);
      return list.filter(Boolean);
    }

    function setLoading(on) {
      if (loader) {
        loader.hidden = !on;
        loader.classList.toggle('is-visible', on);
      }

      if (!submitBtn) return;

      if (on) {
        submitBtn.disabled = true;
        submitBtn.classList.add('loading');
        submitBtn.setAttribute('data-reset-text', submitBtn.textContent);

        var loading = submitBtn.getAttribute('data-loading-text');
        if (loading) submitBtn.textContent = loading;
      } else {
        submitBtn.disabled = false;
        submitBtn.classList.remove('loading');

        var reset = submitBtn.getAttribute('data-reset-text');
        if (reset) submitBtn.textContent = reset;
      }
    }

    function focusField(field) {
      var top = field.getBoundingClientRect().top + window.pageYOffset - 140;
      window.scrollTo({ top: top < 0 ? 0 : top, behavior: 'smooth' });
      setTimeout(function () { field.focus({ preventScroll: true }); }, 350);
    }

    function fail(message, field) {
      setLoading(false);

      if (field) {
        focusField(field);
        return;
      }

      if (errorBox) {
        errorBox.textContent = String(message || text.failed || '').replace(/<[^>]+>/g, '');
        errorBox.hidden = false;
        errorBox.scrollIntoView({ block: 'center', behavior: 'smooth' });
      }
    }

    // Selected delivery option -> label / placeholder of the destination field (branch or postomat).
    function syncShipping() {
      var shipping = selectedShipping();

      destinationBlocks.forEach(function (block) { block.hidden = !shipping; });

      if (shipping && destField) {
        var type = destinationTypes[shipping.receive] || destinationTypes.branch || { label: '' };

        destField.setAttribute('data-receive-type', shipping.receive);
        destField.setAttribute('placeholder', type.label || '');

        if (destLabel) destLabel.textContent = type.label || '';
      }
    }

    if (shippingSelect) {
      shippingSelect.addEventListener('change', function () { syncShipping(); if (destField && destField.getAttribute('data-touched')) checkField(destField); });
      syncShipping();
    }

    // Помилка з'являється лише після взаємодії: поле, яке людина покинула (або змінила), позначаємо «торкнутим»
    // і перевіряємо; далі під час набору помилка зникає, щойно поле стало правильним
    fields().forEach(function (field) {
      // заповнене з кабінету чи браузером — перевіряємо одразу
      if (field.value.trim()) field.setAttribute('data-touched', '1');

      var touch = function () {
        // вибір із підказок спершу пише значення, тому перевірку відкладаємо на мить
        setTimeout(function () {
          field.setAttribute('data-touched', '1');
          checkField(field);
        }, field === cityField || field === destField ? 180 : 0);
      };

      field.addEventListener('blur', touch);
      field.addEventListener('change', touch);
      field.addEventListener('input', function () {
        if (field.getAttribute('data-touched')) checkField(field);
      });
      field.addEventListener('suggest:pick', function () { field.setAttribute('data-touched', '1'); checkField(field); });
    });

    // ---- Delivery suggestions (pattern hydrophob): the city comes from tool/city (local Nova Poshta
    // directory oc_np_warehouse, file fallback), branches / postomats from extension/module/warehouse_suggest
    // for the chosen city.
    function suggest(input, list, source) {
      if (!input || !list) return;

      var timer = null;
      var active = -1;
      var seq = 0;

      function items() { return list.querySelectorAll('.co-suggest__item'); }

      function close() {
        list.hidden = true;
        active = -1;
        input.setAttribute('aria-expanded', 'false');
      }

      function mark(index) {
        var rows = items();
        if (!rows.length) return;
        active = (index + rows.length) % rows.length;
        rows.forEach(function (row, i) { row.setAttribute('aria-selected', i === active ? 'true' : 'false'); });
        rows[active].scrollIntoView({ block: 'nearest' });
      }

      function pick(row) {
        input.value = row.textContent;
        close();
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new CustomEvent('suggest:pick', { bubbles: true }));
      }

      function render(values, emptyText) {
        list.innerHTML = '';
        active = -1;

        values.forEach(function (value) {
          var li = document.createElement('li');
          li.className = 'co-suggest__item';
          li.setAttribute('role', 'option');
          li.textContent = value;
          list.appendChild(li);
        });

        if (!values.length) {
          if (!emptyText) { close(); return; }
          var empty = document.createElement('li');
          empty.className = 'co-suggest__empty';
          empty.textContent = emptyText;
          list.appendChild(empty);
        }

        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
      }

      function load() {
        var ticket = ++seq;

        source(input.value.trim()).then(function (result) {
          if (ticket !== seq || document.activeElement !== input) return;
          if (!result) { close(); return; }
          render(result.items, result.empty);
        }).catch(close);
      }

      input.addEventListener('input', function (event) {
        if (!event.isTrusted) return;
        clearTimeout(timer);
        timer = setTimeout(load, 220);
      });
      input.addEventListener('focus', load);
      input.addEventListener('blur', function () { setTimeout(close, 150); });
      input.addEventListener('keydown', function (event) {
        if (list.hidden) return;

        if (event.key === 'ArrowDown') { event.preventDefault(); mark(active + 1); }
        else if (event.key === 'ArrowUp') { event.preventDefault(); mark(active - 1); }
        else if (event.key === 'Enter' && active > -1) { event.preventDefault(); pick(items()[active]); }
        else if (event.key === 'Escape') { close(); }
      });
      // mousedown fires before blur, so the list is still there when the row is taken
      list.addEventListener('mousedown', function (event) {
        var row = event.target.closest('.co-suggest__item');
        if (!row) return;
        event.preventDefault();
        pick(row);
      });
    }

    function getJson(route) {
      return fetch(url(route), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (response) { return response.json(); });
    }

    suggest(cityField, form.querySelector('[data-city-list]'), function (q) {
      if (q.length < 2) return Promise.resolve(null);

      return getJson('tool/city&q=' + encodeURIComponent(q)).then(function (cities) {
        return { items: Array.isArray(cities) ? cities : [], empty: '' };
      });
    });

    suggest(destField, form.querySelector('[data-destination-list]'), function (q) {
      var shipping = selectedShipping();
      var carrier = shipping ? String(shipping.code || '').replace('delivery.', '') : '';
      var receive = shipping ? shipping.receive : '';

      if (carrier !== 'novaposhta' || ['branch', 'postomat'].indexOf(receive) === -1) {
        return Promise.resolve(null);
      }

      var city = cityField ? cityField.value.trim() : '';
      if (city.length < 2) return Promise.resolve({ items: [], empty: text.cityFirst || '' });

      return getJson('extension/module/warehouse_suggest&carrier=' + carrier + '&type=' + receive +
        '&city=' + encodeURIComponent(city) + '&q=' + encodeURIComponent(q)).then(function (json) {
        return { items: (json && json.items) || [], empty: text.notFound || '' };
      });
    });

    // a new city makes the chosen branch meaningless
    if (cityField && destField) {
      cityField.addEventListener('suggest:pick', function () {
        destField.value = '';
        unmarkField(destField);
      });
    }

    if (shippingSelect && destField) {
      var lastReceive = selectedShipping() ? selectedShipping().receive : '';

      shippingSelect.addEventListener('change', function () {
        var current = selectedShipping();
        var key = current ? current.receive : '';
        // місто лишається; відділення скидаємо, коли змінився тип (відділення ↔ поштомат), і кажемо про це
        if (key !== lastReceive && destField.value.trim() !== '') {
          destField.value = '';
          unmarkField(destField);
          toast(text.destReset, 'info');
        }
        lastReceive = key;
      });
    }

    function request(route, data) {
      var options = { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } };

      if (data) {
        options.method = 'POST';
        options.body = new URLSearchParams(data);
      }

      return fetch(url(route), options);
    }

    function post(route, data) {
      return request(route, data).then(function (response) {
        return response.json().catch(function () { return {}; });
      }).then(function (json) {
        if (json && json.error) throw json.error;
        if (json && json.redirect) throw text.failed;
        return json;
      });
    }

    function track(method, arg) {
      try {
        if (window.ShokeruGA4 && typeof window.ShokeruGA4[method] === 'function') window.ShokeruGA4[method](arg);
      } catch (e) { /* analytics must never block the order */ }
    }

    // Серверні помилки приходять по полях ({firstname: "...", address_1: "..."}) — показуємо під тими ж полями
    var serverFields = { firstname: 'firstname', lastname: 'lastname', email: 'email', telephone: 'telephone' };

    function showServerErrors(error) {
      var first = null;
      var rest = '';

      Object.keys(error).forEach(function (key) {
        var message = error[key];
        if (typeof message !== 'string') return;

        var field = serverFields[key] ? form.querySelector('[name="' + serverFields[key] + '"]') : (key === 'address_1' ? destField : (key === 'city' ? cityField : null));

        if (field) {
          field.setAttribute('data-touched', '1');
          markField(field, message);
          if (!first) first = field;
        } else if (!rest) {
          rest = message;
        }
      });

      if (first) {
        setLoading(false);
        if (rest && errorBox) { errorBox.textContent = rest.replace(/<[^>]+>/g, ''); errorBox.hidden = false; }
        toast(text.errFill, 'error');
        focusField(first);
      } else {
        fail(rest || text.failed);
      }
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      clearErrors();

      // Усі помилки одразу: кожне хибне поле підсвічене, фокус на першому; кнопка не блокується
      var firstField = null;

      fields().forEach(function (field) {
        if (checkField(field, true) && !firstField) firstField = field;
      });

      var shipping = shippingRequired ? selectedShipping() : null;

      if (shippingRequired && (!shipping || !shipping.code)) {
        fail(text.shipping);
        return;
      }

      // Payment
      var payment = value('payment_method');

      if (firstField) {
        toast(text.errFill, 'error');
        fail('', firstField);
        return;
      }

      if (!payment) {
        fail(text.payment);
        return;
      }

      var city = '', address1 = '', address2 = '';

      if (shipping) {
        city = cityField ? cityField.value.trim() : '';
        address1 = destField ? destField.value.trim() : '';
        // The chosen "carrier — receive as" option goes into address_2 for the manager.
        address2 = shipping.title;
      }

      var comment = value('comment');

      setLoading(true);

      if (shipping) track('trackShippingInfo', shipping.title);
      track('trackPaymentInfo', payment);

      var addressData = {
        firstname: value('firstname'),
        lastname: value('lastname'),
        email: value('email'),
        telephone: value('telephone'),
        company: '',
        address_1: address1,
        address_2: address2,
        city: city,
        postcode: '',
        country_id: config.countryId || '',
        zone_id: config.zoneId || '',
        shipping_address: '1'
      };

      var chain;

      if (logged) {
        chain = post('checkout/payment_address/save', addressData).then(function () {
          return shippingRequired ? post('checkout/shipping_address/save', addressData) : null;
        });
      } else {
        chain = post('checkout/guest/save', addressData);
      }

      if (shippingRequired) {
        chain = chain.then(function () {
          // The GET fills the session quotes the save step validates against.
          return request('checkout/shipping_method');
        }).then(function () {
          return post('checkout/shipping_method/save', { shipping_method: shipping.code, comment: comment });
        });
      }

      chain.then(function () {
        return request('checkout/payment_method');
      }).then(function () {
        return post('checkout/payment_method/save', { payment_method: payment, comment: comment, agree: '1' });
      }).then(function () {
        // The order is created here.
        return request('checkout/confirm').then(function (response) { return response.text(); });
      }).then(function () {
        // Cash on delivery: confirm marks the order and the browser goes to success.
        return request('extension/payment/' + payment + '/confirm', {});
      }).then(function () {
        window.location = successUrl;
      }).catch(function (error) {
        if (error && typeof error === 'object') {
          showServerErrors(error);
          return;
        }

        fail(typeof error === 'string' ? error : text.failed);
      });
    });

    initAuth(form, config.auth, phoneValue);
  }

  /* ===== Пропозиція увійти / створити кабінет (account/checkout_auth, порт з autochemicals) =====
     На blur телефону/пошти сервер каже: «ця пошта вже клієнт — увійдіть» або «3-тє замовлення — створіть кабінет».
     Плашка під полем, фокус не перехоплюємо; «Продовжити без входу» / «Не зараз» ховає її до кінця сесії вкладки.
     Код із листа вводиться тут же, у плашці. Після входу сторінка перезавантажується — чекаут підставляє дані
     кабінету, тост показуємо вже після. */
  function initAuth(form, T, phoneVal) {
    if (!T) return;

    var tel = form.querySelector('[name=telephone]');
    var mail = form.querySelector('[name=email]');
    var boxes = { telephone: form.querySelector('[data-co-callout=telephone]'), email: form.querySelector('[data-co-callout=email]') };
    if (!tel || !mail || !boxes.telephone || !boxes.email) return;

    var base = (form.getAttribute('data-base') || '').replace(/\/?$/, '/');
    var KEY = 'shokeruCoAuthOff', last = '', timer = null, state = null, where = null, tick = null;
    var url = function (a) { return base + 'index.php?route=account/checkout_auth/' + a; };
    var off = function () { try { return sessionStorage.getItem(KEY) === '1'; } catch (e) { return false; } };
    var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };

    function post(route, data, cb) {
      var body = new URLSearchParams();
      Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
      fetch(url(route), { method: 'POST', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: body })
        .then(function (r) { return r.json(); })
        .then(cb)
        .catch(function () { cb({ error: T.failed }); });
    }

    function hide() {
      clearInterval(tick);
      ['telephone', 'email'].forEach(function (k) { boxes[k].hidden = true; boxes[k].innerHTML = ''; });
      where = null;
    }

    function show(box, html) {
      hide();
      where = box;
      box.innerHTML = html;
      box.hidden = false;
    }

    function acts(primary, links) {
      return '<div class="co-callout__acts"><button type="button" class="btn-4 co-callout__btn" data-co-go>' + esc(primary) + '</button>' +
        links.map(function (l) { return '<button type="button" class="co-callout__link" ' + l[0] + '>' + esc(l[1]) + '</button>'; }).join('') + '</div>';
    }

    function render(json) {
      hide();
      state = json;
      if (!json || json.action === 'none' || off()) return;

      var login = json.action === 'login';
      var text, btn;

      if (login) {
        text = json.source === 'typed' ? esc(T.login_text) : esc(T.login_found_text).replace('%s', '<b>' + esc(json.masked_email) + '</b>');
        btn = T.login_btn;
      } else if (json.source === 'orders') {
        text = esc(T.suggest_found).replace('%s', '<b>' + esc(json.masked_email) + '</b>'); btn = T.create_btn;
      } else if (json.source === 'typed') {
        text = esc(T.suggest_typed); btn = T.create_btn;
      } else {
        text = esc(T.suggest_none); btn = T.send_create;
      }

      var links = [];
      if (json.source === 'orders') links.push(['data-co-other', T.other_email]);
      links.push(['data-co-off', login ? T.guest : T.later]);

      show(json.source === 'typed' ? boxes.email : boxes.telephone,
        '<p class="co-callout__title">' + esc(login ? T.login_title : T.suggest_title) + '</p>' +
        '<p class="co-callout__text">' + text + '</p>' + acts(btn, links));
    }

    function check() {
      if (off()) return;
      var data = { telephone: phoneVal(tel), email: mail.value.trim(), firstname: (form.querySelector('[name=firstname]') || {}).value || '', lastname: (form.querySelector('[name=lastname]') || {}).value || '' };
      var sig = data.telephone.replace(/\D/g, '').slice(-9) + '|' + data.email.toLowerCase();
      if (sig === last || (sig.length < 10 && !data.email)) return;
      last = sig;
      post('check', data, render);
    }

    var soon = function () { clearTimeout(timer); timer = setTimeout(check, 350); };
    tel.addEventListener('blur', soon);
    tel.addEventListener('change', soon);
    mail.addEventListener('blur', soon);
    mail.addEventListener('change', soon);

    function done(json) {
      try { sessionStorage.setItem('shokeruCoAuthToast', typeof json.success === 'string' ? json.success : ''); } catch (e) {}
      location.reload();
    }

    function error(box, message) {
      var note = box.querySelector('.co-callout__error');
      if (!note) return toast(message, 'error');
      note.textContent = message || '';
      note.hidden = !message;
    }

    // крок коду: 6 цифр із листа, «Підтвердити», повторна відправка після паузи сервера
    function codeStep(json, data) {
      var box = where || boxes.telephone;
      var resendAt = Date.now() + (json.resend || 180) * 1000;

      box.innerHTML =
        '<p class="co-callout__title">' + esc(T.code_title) + '</p>' +
        '<p class="co-callout__text">' + esc(T.code_sent).replace('%s', '<b>' + esc(json.email) + '</b>') + '</p>' +
        '<div class="co-callout__code"><label class="co-label" for="co-auth-code">' + esc(T.code_label) + '</label>' +
        '<input class="co-input" id="co-auth-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*"></div>' +
        '<p class="co-callout__error" role="alert" hidden></p>' +
        '<div class="co-callout__acts"><button type="button" class="btn-4 co-callout__btn" data-co-verify>' + esc(T.code_btn) + '</button>' +
        '<button type="button" class="co-callout__link" data-co-resend disabled></button></div>';
      box.hidden = false;

      var input = box.querySelector('#co-auth-code');
      var resend = box.querySelector('[data-co-resend]');
      var verifyBtn = box.querySelector('[data-co-verify]');

      function paint() {
        var left = Math.ceil((resendAt - Date.now()) / 1000);
        if (left > 0) {
          resend.disabled = true;
          resend.textContent = T.resend_in.replace('%s', Math.floor(left / 60) + ':' + ('0' + left % 60).slice(-2));
        } else {
          resend.disabled = false;
          resend.textContent = T.resend;
          clearInterval(tick);
        }
      }

      clearInterval(tick);
      paint();
      tick = setInterval(paint, 1000);

      function verify() {
        var code = input.value.replace(/\D/g, '');
        if (code.length !== 6) { input.classList.add('is-invalid'); error(box, T.need_code); input.focus(); return; }
        verifyBtn.disabled = true;
        post('verifyCode', { code: code }, function (res) {
          verifyBtn.disabled = false;
          if (res.error) { input.classList.add('is-invalid'); error(box, res.error); input.focus(); return; }
          if (res.choose) { clearInterval(tick); choiceStep(box, res); return; }
          if (res.success) done(res);
        });
      }

      input.addEventListener('input', function () {
        input.value = input.value.replace(/\D/g, '').slice(0, 6);
        input.classList.remove('is-invalid');
        error(box, '');
        if (input.value.length === 6) verify();
      });
      input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); verify(); } });
      verifyBtn.addEventListener('click', verify);
      resend.addEventListener('click', function () {
        resend.disabled = true;
        post('sendCode', data, function (res) {
          if (res.error) { error(box, res.error); if (res.resend) resendAt = Date.now() + res.resend * 1000; }
          else { resendAt = Date.now() + (res.resend || 180) * 1000; error(box, ''); }
          clearInterval(tick); paint(); tick = setInterval(paint, 1000);
        });
      });

      setTimeout(function () { input.focus(); }, 50);
    }

    // розбіжні ім'я/прізвище/телефон у минулих замовленнях — вибір лише після підтвердження пошти
    function choiceStep(box, res) {
      var html = '<p class="co-callout__title">' + esc(res.title) + '</p><p class="co-callout__text">' + esc(res.text) + '</p>';

      Object.keys(res.choose || {}).forEach(function (field) {
        html += '<fieldset class="co-choice-set"><legend>' + esc((res.labels || {})[field] || field) + '</legend>';
        res.choose[field].forEach(function (v, i) {
          html += '<label class="co-choice-opt"><input type="radio" name="co_choice_' + esc(field) + '" value="' + esc(v) + '"' + (i === 0 ? ' checked' : '') + '><span>' + esc(v) + '</span></label>';
        });
        html += '</fieldset>';
      });

      html += '<p class="co-callout__error" role="alert" hidden></p><div class="co-callout__acts"><button type="button" class="btn-4 co-callout__btn" data-co-finish>' + esc(res.button) + '</button></div>';
      box.innerHTML = html;

      var btn = box.querySelector('[data-co-finish]');
      btn.addEventListener('click', function () {
        var d = {};
        Object.keys(res.choose || {}).forEach(function (field) {
          var r = box.querySelector('input[name="co_choice_' + field + '"]:checked');
          if (r) d['choice[' + field + ']'] = r.value;
        });
        btn.disabled = true;
        post('finish', d, function (r) {
          btn.disabled = false;
          if (r.error) { error(box, r.error); return; }
          done(r);
        });
      });

      setTimeout(function () { var f = box.querySelector('input:checked'); if (f) f.focus(); }, 50);
    }

    function start(btn) {
      var typed = state && state.source !== 'orders';
      var email = typed ? mail.value.trim() : '';

      if (typed && !EMAIL_RE.test(email)) {
        mail.setAttribute('data-touched', '1');
        mail.focus();
        toast(T.need_email, 'info');
        return;
      }

      btn.disabled = true;
      var data = typed ? { email: email } : {};

      post('sendCode', data, function (json) {
        btn.disabled = false;
        if (json.error) { toast(json.error, 'error'); return; }
        codeStep(json, data);
      });
    }

    form.addEventListener('click', function (e) {
      var go = e.target.closest('[data-co-go]'), other = e.target.closest('[data-co-other]'), no = e.target.closest('[data-co-off]');
      if (go) { e.preventDefault(); start(go); }
      if (other) { e.preventDefault(); state = { action: 'suggest', source: 'typed' }; hide(); mail.focus(); last = ''; }
      if (no) { e.preventDefault(); try { sessionStorage.setItem(KEY, '1'); } catch (er) {} hide(); }
    });
  }

  // тост після входу/створення кабінету з чекауту (сторінка перезавантажилась)
  function authToast() {
    var msg = null;
    try { msg = sessionStorage.getItem('shokeruCoAuthToast'); sessionStorage.removeItem('shokeruCoAuthToast'); } catch (e) {}
    // features.js (window.shokeruToast) може підвантажитись пізніше за цей файл
    if (msg) setTimeout(function () { toast(msg, 'success'); }, 300);
  }

  function boot() {
    init();
    authToast();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
