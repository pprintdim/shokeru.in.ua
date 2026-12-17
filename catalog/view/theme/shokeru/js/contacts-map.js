/* Карта на сторінці контактів (як у shoker): Leaflet (vendor/leaflet, локально) + тайли OpenStreetMap.
   Бібліотеку тягнемо лише коли карта підходить до екрана. Пін в акцентному кольорі теми; клік по ньому відкриває Google Maps за адресою. */
(function () {
  var el = document.getElementById('contacts-map');
  if (!el) return;

  var lat = Number(el.getAttribute('data-lat'));
  var lng = Number(el.getAttribute('data-lng'));
  if (!isFinite(lat) || !isFinite(lng)) return;

  function loadLeaflet() {
    if (window.L) return Promise.resolve();
    return new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = el.getAttribute('data-leaflet');
      s.onload = resolve;
      s.onerror = reject;
      document.head.appendChild(s);
    });
  }

  function init() {
    var map = L.map(el, { scrollWheelZoom: false, attributionControl: true }).setView([lat, lng], 16);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'
    }).addTo(map);

    var pin = L.divIcon({
      className: 'sk-map-pin',
      html: '<svg width="34" height="44" viewBox="0 0 24 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
        + '<path d="M12 0C5.4 0 0 5.4 0 12c0 8.4 12 20 12 20s12-11.6 12-20c0-6.6-5.4-12-12-12z" fill="currentColor"/>'
        + '<path d="M13.2 5.5 8.5 13h3.2l-1 6.5 4.8-8h-3.3l1-6z" fill="#202222"/></svg>',
      iconSize: [34, 44],
      iconAnchor: [17, 44]
    });

    // за голими координатами Google показує градуси замість адреси — шукаємо за адресою, координати запасні
    var address = (el.getAttribute('data-address') || '').trim();
    var gmaps = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address || (lat + ',' + lng));

    L.marker([lat, lng], { icon: pin, keyboard: true, title: address })
      .addTo(map)
      .bindTooltip(address || el.getAttribute('data-title') || '', { direction: 'top', offset: [0, -44] })
      .on('click', function () { window.open(gmaps, '_blank', 'noopener'); });

    // скрол сторінки не крутить карту, але після кліку по ній колесо вже зумить
    map.once('focus click', function () { map.scrollWheelZoom.enable(); });
    setTimeout(function () { map.invalidateSize(); }, 300);
  }

  function start() { loadLeaflet().then(init).catch(function () {}); }

  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      if (!entries[0].isIntersecting) return;
      io.disconnect();
      start();
    }, { rootMargin: '400px 0px' });
    io.observe(el);
  } else {
    start();
  }
})();
