// Облік «дзвінків»: тап по номеру телефону → внутрішня статистика джерел магазину (ncg/traffic/tap, без третіх сторін).
// Підключається один раз у шапці/підвалі теми: <script src="catalog/view/javascript/ncg-traffic.js" defer></script>
(function () {
  if (window.ncgTrafficTap) return;
  window.ncgTrafficTap = true;
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href^="tel:"]') : null;
    if (!a) return;
    try {
      var url = new URL('index.php?route=ncg/traffic/tap', document.baseURI).href;
      if (navigator.sendBeacon) navigator.sendBeacon(url, '');
      else fetch(url, { method: 'POST', keepalive: true, credentials: 'same-origin' });
    } catch (err) {}
  }, true);
})();
