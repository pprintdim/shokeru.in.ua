// Скрол-хедер тестової сторінки (product/showcase3d): оберт ОСА 928 Power кадрами на canvas.
// Кадри — листи 4×4 (16 кадрів у файлі, 15 fps): ПК — 1280×720 (d/), телефон — 540×720 з моделлю по центру (m/).
// Секція закріплена (sticky); прогрес закріплення p 0..1 → безперервний індекс картки s = p·(N−1):
// кадр = між кадрами-зупинками сусідніх карток (дробовий кадр = суміш двох сусідніх), картка = найближча до s.
// ПК: модель відпливає від картки (картка праворуч — модель ліворуч і навпаки); один жест колеса/тачпада = один крок,
// перехід по часу, інерція тачпада під час кроку ковтається; вгору з першої і вниз з останньої картки — звичайний скрол.
// Телефон: модель зверху, картка знизу, кадри й картки просто за скролом. Без JS і при reduced-motion — постер і картки списком.
(() => {
	const host = document.querySelector('[data-skh]');

	if (!host || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

	const DESK = matchMedia('(min-width: 901px)').matches;
	const cards = [...host.querySelectorAll('.skh-card')];
	const dots = [...host.querySelectorAll('.skh__dots li')];
	const N = cards.length;
	const STOPS = cards.map(c => +c.dataset.stop || 0);
	const SIDE = cards.map(c => c.dataset.pos);
	const COUNT = +host.dataset.count || 1, PER = 16, COLS = 4;
	const FW = DESK ? 1280 : 540, FH = 720;
	// центр моделі в кадрі (частки ширини/висоти) — модель у вихідному ролику стоїть праворуч
	const OBJ_X = DESK ? 0.746 : 0.5, OBJ_Y = 0.53;
	const BG = '#101614';
	const base = DESK ? host.dataset.frames : host.dataset.mframes;
	const ver = host.dataset.ver || '';
	const sticky = host.querySelector('.skh__sticky');
	const canvas = host.querySelector('.skh__c');
	const ctx = canvas.getContext('2d');
	const hint = host.querySelector('.skh__hint');
	const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
	const ease = x => 0.5 - Math.cos(Math.PI * clamp(x)) / 2;

	host.classList.add('is-on');
	host.style.setProperty('--skh-n', N);

	// шапка сайту fixed — закріплення під нею
	const header = document.querySelector('.header');
	const setTop = () => host.style.setProperty('--skh-top', (header ? header.offsetHeight : 0) + 'px');
	setTop();

	// ── листи кадрів: спершу той, де стоїть перша зупинка (і попередні — для інтро), далі решта, не більше 3 одночасно
	const SHEETS = Math.ceil(COUNT / PER);
	const sheets = new Array(SHEETS).fill(null);
	const first = Math.floor(STOPS[0] / PER);
	const queue = [first, ...Array.from({ length: SHEETS }, (_, i) => i).filter(i => i !== first)];
	let inFlight = 0, dirty = true;
	const pump = () => {
		while (inFlight < 3 && queue.length) {
			const i = queue.shift(), img = new Image();
			inFlight++;
			img.decoding = 'async';
			img.onload = () => { (img.decode ? img.decode() : Promise.resolve()).catch(() => {}).then(() => { sheets[i] = img; inFlight--; dirty = true; pump(); }); };
			img.onerror = () => { inFlight--; pump(); };
			img.src = base + 's' + String(i + 1).padStart(2, '0') + '.webp?v=' + ver;
		}
	};
	pump();

	// найближчий завантажений кадр до f (поки лист не догрузився — малюємо сусідній)
	const loaded = f => {
		const s = Math.floor(f / PER);
		if (sheets[s]) return f;
		for (let d = 1; d < SHEETS; d++) {
			if (s - d >= 0 && sheets[s - d]) return (s - d) * PER + PER - 1;
			if (s + d < SHEETS && sheets[s + d]) return Math.min(COUNT - 1, (s + d) * PER);
		}
		return -1;
	};

	// ── геометрія
	let W = 0, H = 0, dpr = 1;
	const fit = () => {
		dpr = Math.min(devicePixelRatio || 1, 2);
		W = canvas.clientWidth; H = canvas.clientHeight;
		canvas.width = Math.round(W * dpr); canvas.height = Math.round(H * dpr);
		dirty = true;
	};
	new ResizeObserver(() => { setTop(); fit(); }).observe(canvas);
	fit();

	const blit = (f, alpha, dx, dy, dw, dh) => {
		const img = sheets[Math.floor(f / PER)], k = f % PER;
		ctx.globalAlpha = alpha;
		ctx.drawImage(img, (k % COLS) * FW, Math.floor(k / COLS) * FH, FW, FH, dx, dy, dw, dh);
	};
	// краї кадру розчиняються у фон (фон ролика однотонний, але шов на межі кадру не має читатись)
	const feather = (dx, dy, dw, dh) => {
		const e = Math.min(90, dw * 0.12);
		ctx.globalAlpha = 1;
		const side = (x0, x1) => { const g = ctx.createLinearGradient(x0, 0, x1, 0); g.addColorStop(0, BG); g.addColorStop(1, 'rgba(16,22,20,0)'); ctx.fillStyle = g; ctx.fillRect(Math.min(x0, x1), dy, Math.abs(x1 - x0), dh); };
		side(dx, dx + e); side(dx + dw, dx + dw - e);
		ctx.fillStyle = BG;
		if (dx > 0) ctx.fillRect(0, 0, Math.ceil(dx), H);
		if (dx + dw < W) ctx.fillRect(Math.floor(dx + dw), 0, W, H);
	};

	let drawnF = -1, drawnX = NaN, ready = false;
	const draw = (f, objX) => {
		const fi = Math.floor(f), a = f - fi;
		const f0 = loaded(fi);
		if (f0 < 0 || !W) return;
		if (!dirty && Math.abs(f - drawnF) < 0.01 && Math.abs(objX - drawnX) < 0.3) return;
		dirty = false; drawnF = f; drawnX = objX;
		// ПК: кадр на всю висоту сцени, центр моделі — у точці objX; телефон: модель у верхніх ~60 % (картка знизу)
		const s = DESK ? (H / FH) * 1.04 : Math.min((H * 0.6) / FH, (W * 1.1) / FW);
		const dw = FW * s, dh = FH * s;
		const dx = objX - OBJ_X * dw;
		const dy = (DESK ? H * 0.5 : H * 0.31) - OBJ_Y * dh;
		ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
		ctx.globalAlpha = 1;
		ctx.fillStyle = BG;
		ctx.fillRect(0, 0, W, H);
		blit(f0, 1, dx, dy, dw, dh);
		if (f0 === fi && a > 0.02 && fi + 1 < COUNT && loaded(fi + 1) === fi + 1) blit(fi + 1, a, dx, dy, dw, dh);
		feather(dx, dy, dw, dh);
		if (!ready) { ready = true; host.classList.add('is-ready'); }
	};

	// ── прогрес закріплення
	let start = 0, end = 1;
	const measure = () => {
		const top = parseFloat(getComputedStyle(host).getPropertyValue('--skh-top')) || 0;
		start = scrollY + host.getBoundingClientRect().top - top;
		end = start + Math.max(1, host.offsetHeight - sticky.offsetHeight);
	};
	measure();
	addEventListener('resize', measure);
	addEventListener('load', measure, { once: true });
	const progress = () => clamp((scrollY - start) / (end - start));

	// ── кадр
	let cur = 0, sp = progress(), last = performance.now(), visible = true, tw = 0;
	// «подих» у стоянці: модель не завмирає на кадрі-зупинці, а ледь погойдується навколо нього (±SWAY кадрів, період 5 с)
	const SWAY = 4, SWAY_T = 5;
	let rest = 0, restPh = 0;
	// інтро: на старті модель докручується з кадру 0 до першої зупинки (якщо листи встигли)
	let intro = sp < 0.001 ? 0 : -1, introT = 0;
	const setCard = k => {
		if (k === cur) return;
		cards[cur].classList.remove('is-cur'); dots[cur] && dots[cur].classList.remove('is-cur');
		cards[k].classList.add('is-cur'); dots[k] && dots[k].classList.add('is-cur');
		cur = k;
	};
	const sideX = side => (side === 'l' ? 0.66 : 0.34) * W;

	const frame = now => {
		const dt = Math.min(0.05, (now - last) / 1000); last = now;
		const p = progress();
		sp += (p - sp) * (1 - Math.exp(-dt * (DESK ? 9 : 7)));
		if (Math.abs(p - sp) < 0.0004) sp = p;
		const s = sp * (N - 1), i0 = Math.min(N - 2, Math.floor(s)), u = s - i0;
		let f = STOPS[i0] + (STOPS[i0 + 1] - STOPS[i0]) * u;
		setCard(Math.round(s));
		if (hint) hint.classList.toggle('is-off', p > 0.02);

		if (intro >= 0) {
			if (p > 0.002) intro = -1;
			else if (sheets.slice(0, first + 1).every(Boolean)) {
				introT += dt;
				intro = STOPS[0] * ease(introT / 2.4);
				f = intro;
				if (introT >= 2.4) intro = -1;
			} else if (now > 2500) intro = -1;
			else f = STOPS[0];
		}

		const settled = intro < 0 && !tw && Math.abs(p - sp) < 0.0006;
		rest += ((settled ? 1 : 0) - rest) * (1 - Math.exp(-dt * (settled ? 0.9 : 8)));
		if (rest < 0.002 && !settled) { rest = 0; restPh = 0; } else restPh += dt;
		f += rest * SWAY * Math.sin(restPh * 2 * Math.PI / SWAY_T);

		const objX = DESK ? sideX(SIDE[i0]) + (sideX(SIDE[i0 + 1]) - sideX(SIDE[i0])) * ease(u) : W / 2;
		draw(clamp(f, 0, COUNT - 1), objX);
		if (visible && !document.hidden) requestAnimationFrame(frame);
	};
	const run = () => { last = performance.now(); requestAnimationFrame(frame); };
	new IntersectionObserver(es => { const was = visible; visible = es[0].isIntersecting; if (visible && !was) run(); }, { rootMargin: '120px' }).observe(host);
	document.addEventListener('visibilitychange', () => { if (!document.hidden && visible) run(); });
	run();

	if (!DESK) return;

	// ── ПК: покрокова прокрутка закріпленої зони
	const at = i => start + (end - start) * (i / (N - 1));
	const nearest = () => Math.round(progress() * (N - 1));
	let idx = 0, busyUntil = 0, stepT = 0, lastT = 0, lastMag = 0, acc = 0, mode = 'eat', below = false;
	// з місця — плавний розгін і гальмування; якщо попередній перехід ще йде — без повторного розгону (ease-out)
	const easeOut = x => 1 - Math.pow(1 - clamp(x), 3);
	const tween = (y, dur) => {
		const fn = tw ? easeOut : ease;
		cancelAnimationFrame(tw);
		const y0 = scrollY, t0 = performance.now();
		const step = now => {
			const k = clamp((now - t0) / (dur * 1000));
			scrollTo({ top: y0 + (y - y0) * fn(k), behavior: 'instant' });
			if (k < 1) tw = requestAnimationFrame(step); else tw = 0;
		};
		tw = requestAnimationFrame(step);
	};
	const go = (i, now) => {
		const dur = clamp(Math.abs(STOPS[i] - STOPS[idx]) / 15 / 1.8, 1, 1.6);
		// інерцію жесту, що запустив крок, ковтаємо лише першу половину переходу — далі новий жест одразу веде на наступну картку
		idx = i; acc = 0; stepT = now; busyUntil = now + dur * 500;
		tween(at(i), dur);
	};

	addEventListener('wheel', e => {
		if (e.ctrlKey) return; // жест масштабу
		const y = scrollY, now = performance.now();
		const d = e.deltaMode === 1 ? e.deltaY * 16 : e.deltaY, mag = Math.abs(d);
		if (!mag) return;
		// новий жест, а не хвіст інерції: пауза між подіями або різкий ріст сили
		let startG = now - lastT > 160 || (mode !== 'native' && mag > lastMag * 1.6 + 6);
		// дрібний хвіст інерції після паузи — не новий жест
		if (startG && mag < 10 && now - stepT < 1800) startG = false;
		lastT = now; lastMag = mag;
		measure();
		const inZone = y >= start - 2 && y <= end + 2;
		if (startG) {
			const busy = now < busyUntil, dir = d > 0 ? 1 : -1, LAST = N - 1;
			if (!busy && !tw) idx = nearest();
			acc = 0; below = y > end + 2;
			if (!inZone) mode = 'native';
			else if (busy) mode = 'eat';
			else if ((dir < 0 && idx === 0) || (dir > 0 && idx === LAST)) mode = 'native';
			else mode = 'step';
		}
		// звичайний скрол знизу зайшов у закріплену зону — одразу на останню картку, далі вгору — кроками
		if (mode === 'native' && below && inZone && d < 0) {
			e.preventDefault(); cancelAnimationFrame(tw); tw = 0;
			idx = N - 1; busyUntil = now + 500; scrollTo({ top: at(N - 1), behavior: 'instant' }); mode = 'eat'; below = false;
			return;
		}
		if (mode === 'native') return;
		if (!inZone) { mode = 'native'; return; }
		e.preventDefault();
		if (mode !== 'step') return;
		acc += d;
		if (Math.abs(acc) < 12) return;
		go(clamp(idx + (acc > 0 ? 1 : -1), 0, N - 1), now);
		mode = 'eat';
	}, { passive: false });

	// клавіатура/смуга прокрутки працюють нативно; якщо скрол зупинився між картками — доводка до найближчої
	let settle = 0;
	addEventListener('scroll', () => {
		clearTimeout(settle);
		settle = setTimeout(() => {
			if (tw || performance.now() < busyUntil) return;
			const p = progress();
			if (p <= 0 || p >= 1) return;
			const k = nearest();
			if (Math.abs(scrollY - at(k)) > 4) { idx = k; tween(at(k), 0.5); }
		}, 180);
	}, { passive: true });
})();
