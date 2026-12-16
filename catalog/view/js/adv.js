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
	var cards = Array.prototype.slice.call(root.querySelectorAll('[data-adv-card]'));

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
			[cards].forEach(function (list) {
				if (!list[bk] || !list[bp]) return;
				list[bp].classList.remove('is-cur');
				list[bp].classList.toggle('is-up', bk > bp);
				list[bk].classList.remove('is-up');
				list[bk].classList.add('is-cur');
			});
		}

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

	// ── ПК (миша/тачпад): один жест колеса = один пункт, доки кроками не дійшли до останнього (далі до перезавантаження — звичайний скрол; так само, якщо сторінка вже нижче секції — знизу кроків нема). Скрол доводиться так, щоб вузол пункту став на рівень заряду;
	// інерція жесту ковтається. Вниз з останнього й угору з першого — звичайний скрол сторінки. Телефон — нативний скрол.
	if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

	var desk = function () { return window.innerWidth >= 1024; };
	var anchorK = function () { return window.innerWidth < 1024 ? 0.62 : 0.55; };
	// позиція сторінки, за якої вузол i стоїть рівно на лінії заряду (+2 px — щоб пункт точно ввімкнувся)
	var yOf = function (i) { return window.scrollY + track.getBoundingClientRect().top + y0 + nodeY[i] - window.innerHeight * anchorK() + 2; };
	var nearest = function () {
		var best = 0, d = Infinity, y = window.scrollY;

		for (var i = 0; i < nodeY.length; i++) { var di = Math.abs(yOf(i) - y); if (di < d) { d = di; best = i; } }

		return best;
	};
	var ease = function (x) { return 0.5 - Math.cos(Math.PI * x) / 2; };
	var easeOut = function (x) { return 1 - Math.pow(1 - x, 3); };
	var tw = 0, idx = 0, busyUntil = 0, lastT = 0, lastMag = 0, acc = 0, mode = 'native', stepT = 0, out = 0;
	// кроки — лише до першого доходу до останнього пункту: дійшли кроками донизу — до перезавантаження скрол звичайний
	var done = false;
	var tween = function (y, dur) {
		var fn = tw ? easeOut : ease, y0s = window.scrollY, t0 = performance.now();

		cancelAnimationFrame(tw);

		var stepF = function (now) {
			var k = Math.min(1, (now - t0) / (dur * 1000));

			window.scrollTo({ top: y0s + (y - y0s) * fn(k), behavior: 'instant' });
			tw = k < 1 ? requestAnimationFrame(stepF) : 0;
		};

		tw = requestAnimationFrame(stepF);
	};
	var go = function (i, now) {
		idx = i; acc = 0; stepT = now; busyUntil = now + 650;
		tween(yOf(i), 0.75);
	};
	// зона кроків: лінія заряду між першим і останнім вузлом (з невеликим запасом)
	var zone = function () {
		var y = window.scrollY;

		return y >= yOf(0) - 6 && y <= yOf(nodeY.length - 1) + 6;
	};

	window.addEventListener('wheel', function (e) {
		if (e.ctrlKey || !desk()) return;

		// останній пункт уже досягнуто: інерцію жесту, що туди привів, ще ковтаємо, далі — звичайний скрол
		if (done) { if (performance.now() < busyUntil) e.preventDefault(); return; }

		var now = performance.now(), d = e.deltaMode === 1 ? e.deltaY * 16 : e.deltaY, mag = Math.abs(d);

		if (!mag || Math.abs(e.deltaX) > mag) return;

		var startG = now - lastT > 160 || (mode !== 'native' && mag > lastMag * 1.6 + 6);

		if (startG && mag < 10 && now - stepT < 1800) startG = false;
		lastT = now; lastMag = mag;

		var dir = d > 0 ? 1 : -1, LAST = nodeY.length - 1, inZone = zone();

		// поза зоною — звичайний скрол
		if (!inZone) { mode = 'native'; out = 0; return; }

		if (startG) {
			if (now >= busyUntil && !tw) idx = nearest();
			acc = 0; out = 0;

			if (now < busyUntil) mode = 'eat';
			else if ((dir < 0 && idx === 0) || (dir > 0 && idx === LAST)) { mode = 'native'; out = dir; }
			else mode = 'step';
		} else if (mode === 'native' && out !== dir) {
			// жест почався поза зоною й заїхав у неї — ловимо на першому (згори) чи останньому (знизу) пункті, далі кроками
			e.preventDefault();
			go(dir > 0 ? 0 : LAST, now);
			mode = 'eat';
			return;
		}

		if (mode === 'native') return;

		e.preventDefault();

		if (mode !== 'step') return;

		acc += d;

		if (Math.abs(acc) < 12) return;

		var fwd = acc > 0, to = Math.min(LAST, Math.max(0, idx + (fwd ? 1 : -1)));

		go(to, now);
		mode = 'eat';
		if (to === LAST && fwd) done = true;
	}, { passive: false });

	// смуга прокрутки / клавіатура — нативно; зупинились між пунктами — м'яка доводка до найближчого
	var settle = 0;

	// сторінка вже нижче секції (доскролили будь-як чи браузер відновив позицію) — знизу заходимо звичайним скролом, кроки вимкнені
	var below = function () {
		if (!done && window.scrollY > yOf(nodeY.length - 1) + 6) done = true;
	};

	below();
	window.addEventListener('load', below, { once: true });

	window.addEventListener('scroll', function () {
		below();
		clearTimeout(settle);
		settle = setTimeout(function () {
			if (done || !desk() || tw || performance.now() < busyUntil || !zone()) return;

			var k = nearest();

			if (Math.abs(window.scrollY - yOf(k)) > 4) { idx = k; tween(yOf(k), 0.5); }
		}, 200);
	}, { passive: true });
})();
