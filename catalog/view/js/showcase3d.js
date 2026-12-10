// 3D-вітрина шокерів (product/showcase3d): ролі center/left/right/back крутяться стрілками, клавішами ←/→ і свайпом.
// Під час переходу (650 мс) нові натискання ігноруються. Центральна модель трохи повертається за курсором.
(function () {
	var root = document.querySelector('[data-sc3d]');

	if (!root) return;

	var items = Array.prototype.slice.call(root.querySelectorAll('[data-sc3d-item]'));
	var count = items.length;

	if (!count) return;

	var nameEl = root.querySelector('[data-sc3d-name]');
	var priceEl = root.querySelector('[data-sc3d-price]');
	var leadEl = root.querySelector('[data-sc3d-lead]');
	var moreEl = root.querySelector('[data-sc3d-more]');
	var DURATION = 650;
	var active = 0;
	var animating = false;

	var ROLES = ['is-center', 'is-left', 'is-right', 'is-back', 'is-hidden'];

	function roleOf(i) {
		var d = (i - active + count) % count;

		if (d === 0) return 'is-center';
		if (d === 1) return 'is-right';
		if (d === count - 1) return 'is-left';
		if (d === 2) return 'is-back';

		// решта товарів чекає за кадром — інакше 12 моделей злипаються в одну точку «позаду»
		return 'is-hidden';
	}

	function render() {
		items.forEach(function (item, i) {
			var role = roleOf(i);

			ROLES.forEach(function (r) { item.classList.toggle(r, r === role); });
			item.setAttribute('aria-hidden', role === 'is-center' ? 'false' : 'true');
		});

		var cur = items[active];

		root.style.setProperty('--sc3d-bg', cur.getAttribute('data-bg'));
		root.style.setProperty('--sc3d-panel', cur.getAttribute('data-panel'));
	}

	function swapText() {
		var cur = items[active];

		root.classList.add('is-swapping');

		window.setTimeout(function () {
			if (nameEl) nameEl.textContent = cur.getAttribute('data-name');
			if (priceEl) priceEl.textContent = cur.getAttribute('data-price');
			if (leadEl) leadEl.textContent = cur.getAttribute('data-lead');
			if (moreEl) moreEl.setAttribute('href', cur.getAttribute('data-href'));
			root.classList.remove('is-swapping');
		}, 250);
	}

	function navigate(dir) {
		if (animating) return;
		animating = true;

		active = dir === 'next' ? (active + 1) % count : (active + count - 1) % count;

		render();
		swapText();

		window.setTimeout(function () { animating = false; }, DURATION);
	}

	render();

	var prev = root.querySelector('[data-sc3d-prev]');
	var next = root.querySelector('[data-sc3d-next]');

	if (prev) prev.addEventListener('click', function () { navigate('prev'); });
	if (next) next.addEventListener('click', function () { navigate('next'); });

	// клавіші — коли секція на екрані
	var visible = true;

	if ('IntersectionObserver' in window) {
		new IntersectionObserver(function (entries) { visible = entries[0].isIntersecting; }).observe(root);
	}

	document.addEventListener('keydown', function (e) {
		if (!visible || e.defaultPrevented || /input|textarea|select/i.test((e.target && e.target.tagName) || '')) return;
		if (e.key === 'ArrowRight') navigate('next');
		if (e.key === 'ArrowLeft') navigate('prev');
	});

	// свайп на телефоні
	var x0 = null;

	root.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
	root.addEventListener('touchend', function (e) {
		if (x0 === null) return;

		var dx = e.changedTouches[0].clientX - x0;

		x0 = null;

		if (Math.abs(dx) > 40) navigate(dx < 0 ? 'next' : 'prev');
	}, { passive: true });

	// легкий поворот центральної моделі за курсором (лише ПК і без reduced-motion)
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var fine = window.matchMedia && window.matchMedia('(pointer: fine)').matches;

	if (!reduce && fine) {
		root.addEventListener('mousemove', function (e) {
			var r = root.getBoundingClientRect();
			var k = ((e.clientX - r.left) / r.width - .5) * 2;

			root.style.setProperty('--sc3d-tilt', (k * 10).toFixed(2) + 'deg');
		});
		root.addEventListener('mouseleave', function () { root.style.setProperty('--sc3d-tilt', '0deg'); });
	}

	// прогріваємо картинки, щоб перший перехід не блимав
	items.forEach(function (item) {
		var img = item.querySelector('img');

		if (img && img.src) {
			var pre = new Image();

			pre.src = img.src;
		}
	});
})();
