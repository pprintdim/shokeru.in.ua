/* ncg-guard: мітка «секунд на сторінці» на кожен POST цієї сторінки (див. catalog/model/ncg/guard.php).
   fetch / XMLHttpRequest / jQuery.ajax — заголовок X-NCG-T; звичайна форма — приховане поле ncg_t.
   Лише той самий домен; нічого не зберігає, cookie не ставить — тому вантажиться без згоди на cookie. */
(function () {
  'use strict';
  if (window.__ncgGuard) return;
  window.__ncgGuard = true;

  function secs() {
    return String(Math.round((window.performance && performance.now ? performance.now() : 0) / 1000));
  }

  function sameOrigin(url) {
    try {
      return new URL(url, location.href).origin === location.origin;
    } catch (e) {
      return false;
    }
  }

  if (window.fetch) {
    var origFetch = window.fetch;
    window.fetch = function (input, init) {
      try {
        var url = typeof input === 'string' ? input : (input && input.url) || '';
        var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
        if (method === 'POST' && sameOrigin(url)) {
          init = init || {};
          var h = new Headers(init.headers || (input && input.headers) || {});
          h.set('X-NCG-T', secs());
          init.headers = h;
        }
      } catch (e) { /* ніколи не ламаємо запит */ }
      return origFetch.call(this, input, init);
    };
  }

  var XHR = window.XMLHttpRequest && window.XMLHttpRequest.prototype;
  if (XHR) {
    var origOpen = XHR.open;
    var origSend = XHR.send;
    XHR.open = function (method, url) {
      this.__ncgPost = String(method || '').toUpperCase() === 'POST' && sameOrigin(url);
      return origOpen.apply(this, arguments);
    };
    XHR.send = function () {
      if (this.__ncgPost) {
        try { this.setRequestHeader('X-NCG-T', secs()); } catch (e) { /* ignore */ }
      }
      return origSend.apply(this, arguments);
    };
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || String(form.method || '').toUpperCase() !== 'POST' || !sameOrigin(form.action || location.href)) return;
    var input = form.querySelector('input[name="ncg_t"]');
    if (!input) {
      input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'ncg_t';
      form.appendChild(input);
    }
    input.value = secs();
  }, true);
})();
