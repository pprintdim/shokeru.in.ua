// «Переваги роботи з нами» (data-adv): лаймовий заряд біжить лінією за скролом і вмикає вузли пунктів.
// Голова заряду — точка лінії на рівні ~55 % висоти екрана (телефон — 62 %), рух згладжений і не залежить від частоти екрана.
// Секція не закріплюється, колесо не перехоплюється: угору заряд просто відкочується, вузли гаснуть без спалахів.
// Кадри крутяться лише поки заряд рухається. При reduced-motion — усі пункти увімкнені, лінія повна.
(function () {
	var root = document.querySelector('[data-adv]');

	if (!root) return;

	var track = root.querySelector('[data-adv-list]');
	var rail = root.querySelector('[data-adv-rail]');
	var fill = root.querySelector('[data-adv-fill]');
	var spark = root.querySelector('[data-adv-spark]');
	var items = Array.prototype.slice.call(root.querySelectorAll('[data-adv-item]'));
	var bigs = Array.prototype.slice.call(root.querySelectorAll('[data-adv-big]'));
	var cards = Array.prototype.slice.call(root.querySelectorAll('[data-adv-card]'));
	var curEl = root.querySelector('[data-adv-cur]');

	if (!track || !rail || items.length < 2) return;

	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var nodeY = [], H = 0, y0 = 0;

	var measure = function () {
		var top = track.getBoundingClientRect().top;

		nodeY = items.map(function (item) {
			var r = item.querySelector('.adv__node').getBoundingClientRect();

			return r.top + r.height / 2 - top;
		});
		y0 = nodeY[0];
		H = Math.max(1, nodeY[nodeY.length - 1] - y0);
		nodeY = nodeY.map(function (y) { return y - y0; });
		rail.style.top = y0 + 'px';
		rail.style.height = H + 'px';
	};

	if (reduced) {
		measure();
		fill.style.transform = 'scaleY(1)';
		items.forEach(function (item) { item.classList.add('is-lit'); });
		window.addEventListener('resize', measure);
		return;
	}

	root.classList.add('is-js');

	var v = -1, raf = 0, last = 0, cur = -1, movedAt = 0, ready = false;
	var lit = items.map(function () { return false; });
	var clamp = function (x, a, b) { return Math.min(b, Math.max(a, x)); };

	var target = function () {
		var anchor = window.innerHeight * (window.innerWidth < 1024 ? 0.62 : 0.55);

		return clamp(anchor - (track.getBoundingClientRect().top + y0), -60, H + 60);
	};

	var setCur = function (k) {
		if (k === cur) return;

		var prev = cur;

		if (prev >= 0) items[prev].classList.remove('is-cur');
		if (k >= 0) items[k].classList.add('is-cur');

		// ліва панель (номер, назва, опис): новий пункт заходить знизу (вперед) або згори (назад), старий іде в протилежний бік
		var bk = Math.max(0, k), bp = Math.max(0, prev);

		if (bk !== bp) {
			[bigs, cards].forEach(function (list) {
				if (!list[bk] || !list[bp]) return;
				list[bp].classList.remove('is-cur');
				list[bp].classList.toggle('is-up', bk > bp);
				list[bk].classList.remove('is-up');
				list[bk].classList.add('is-cur');
			});
		}

		if (curEl) curEl.textContent = (bk < 9 ? '0' : '') + (bk + 1);
		cur = k;
	};

	var draw = function () {
		var p = clamp(v, 0, H);

		fill.style.transform = 'scaleY(' + (p / H).toFixed(4) + ')';
		spark.style.transform = 'translate3d(0,' + p.toFixed(1) + 'px,0)';

		var k = -1;

		for (var i = 0; i < items.length; i++) {
			var on = v >= nodeY[i] - 1;

			if (on !== lit[i]) {
				lit[i] = on;
				items[i].classList.toggle('is-lit', on);

				// спалах лише на вмиканні під час руху вниз
				if (on && ready) {
					items[i].classList.remove('is-hit');
					void items[i].offsetWidth;
					items[i].classList.add('is-hit');
				} else {
					items[i].classList.remove('is-hit');
				}
			}

			if (on) k = i;
		}

		setCur(k);
	};

	var frame = function (now) {
		var dt = Math.min(0.05, (now - last) / 1000);

		last = now;

		var t = target(), d = t - v;

		v += d * (1 - Math.exp(-4.5 * dt));

		if (Math.abs(d) > 0.3) movedAt = now;
		else v = t;

		draw();

		// заряд видно, поки рухається, і ще трохи після зупинки; на кінцях лінії — ні
		spark.classList.toggle('is-on', v > 0 && v < H && now - movedAt < 900);

		raf = (Math.abs(t - v) > 0.01 || now - movedAt < 900) ? requestAnimationFrame(frame) : 0;
	};

	var kick = function () {
		if (raf) return;

		last = performance.now();
		raf = requestAnimationFrame(frame);
	};

	measure();
	v = target();
	draw();
	ready = true;

	window.addEventListener('scroll', kick, { passive: true });
	window.addEventListener('resize', function () { measure(); kick(); });
	window.addEventListener('load', function () { measure(); kick(); }, { once: true });

	if (window.ResizeObserver) new ResizeObserver(function () { measure(); kick(); }).observe(track);
})();
