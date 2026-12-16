// Промо-банер, темний варіант (data-promo): is-in — для спливання контурної знижки; ролик вантажиться лише коли банер підходить до екрана,
// грає поки видно, на паузі поза екраном. Телефон бере легшу версію (data-src-m), reduced-motion — лише постер.
(function () {
	var root = document.querySelector('[data-promo]');

	if (!root) return;

	var video = root.querySelector('[data-promo-video]');
	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var loaded = false;

	var load = function () {
		if (loaded || !video || reduced) return;
		loaded = true;

		var src = (window.innerWidth < 768 && video.getAttribute('data-src-m')) || video.getAttribute('data-src');

		video.src = src;
		video.preload = 'auto';
	};

	var play = function (on) {
		if (!video || reduced) return;

		if (on) {
			load();
			var p = video.play();

			if (p && p.catch) p.catch(function () {});
		} else if (!video.paused) {
			video.pause();
		}
	};

	if (!('IntersectionObserver' in window)) {
		root.classList.add('is-in');
		play(true);
		return;
	}

	// підвантаження заздалегідь — за екран до банера
	new IntersectionObserver(function (e) {
		if (e[0].isIntersecting) load();
	}, { rootMargin: '0px 0px 100% 0px' }).observe(root);

	new IntersectionObserver(function (e) {
		var r = e[0].intersectionRatio;

		if (r >= .3) root.classList.add('is-in');
		else if (!e[0].isIntersecting) root.classList.remove('is-in');

		play(e[0].isIntersecting);
	}, { threshold: [0, .3] }).observe(root);
})();
