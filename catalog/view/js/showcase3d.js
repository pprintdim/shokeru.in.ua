// 3D-вітрина шокерів (product/showcase3d): центральна модель + кільце з решти товарів, крутяться стрілками, клавішами ←/→ і свайпом.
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
	var cartEl = root.querySelector('[data-sc3d-cart]');
	var DURATION = 650;
	var active = 0;
	var animating = false;

	var ROLES = ['is-center', 'is-ring'];

	// кільце: усі моделі стоять на еліпсі навколо центральної. JS дає кожній кут (--sin, --depth: 1 — спереду, 0 — позаду),
	// а позицію, висоту й яскравість рахує CSS з параметрів еліпса (--ring-* у .sc3d, свої на телефоні)
	function offsetOf(i) {
		var d = (i - active + count) % count;

		return d > count / 2 ? d - count : d;
	}

	function render() {
		items.forEach(function (item, i) {
			var d = offsetOf(i);
			var role = d === 0 ? 'is-center' : 'is-ring';
			var a = d * 2 * Math.PI / count;

			ROLES.forEach(function (r) { item.classList.toggle(r, r === role); });
			item.style.setProperty('--sin', Math.sin(a).toFixed(4));
			item.style.setProperty('--depth', ((1 + Math.cos(a)) / 2).toFixed(4));
			item.style.zIndex = d === 0 ? 30 : 20 - Math.abs(d);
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
			if (cartEl) { cartEl.setAttribute('data-id', cur.getAttribute('data-id')); cartEl.setAttribute('data-min', cur.getAttribute('data-min') || '1'); }
			root.classList.remove('is-swapping');
		}, 250);
	}

	function navigate(dir) {
		goTo(dir === 'next' ? (active + 1) % count : (active + count - 1) % count);
	}

	function goTo(i) {
		if (animating || i === active) return;
		animating = true;

		active = i;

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
		// стрілки — лише секції, що займає більшу частину екрана (під вітриною стоїть секція категорій зі своїми стрілками)
		new IntersectionObserver(function (entries) { visible = entries[0].intersectionRatio > .5; }, { threshold: [0, .5, 1] }).observe(root);
	}

	document.addEventListener('keydown', function (e) {
		if (!visible || e.defaultPrevented || /input|textarea|select/i.test((e.target && e.target.tagName) || '')) return;
		if (e.key === 'ArrowRight') navigate('next');
		if (e.key === 'ArrowLeft') navigate('prev');
	});

	// клік по будь-якій моделі кільця — вона виїжджає в центр
	items.forEach(function (item, i) {
		item.addEventListener('click', function () {
			if (!item.classList.contains('is-center')) goTo(i);
		});
	});

	// «До кошика» — штатний cart.add (common.js): тост, лічильник у шапці, перезавантаження кошика
	if (cartEl) {
		cartEl.addEventListener('click', function () {
			var id = cartEl.getAttribute('data-id');

			if (!id || typeof window.cart === 'undefined') return;

			cartEl.classList.add('is-busy');
			window.cart.add(id, cartEl.getAttribute('data-min') || 1, function () {
				cartEl.classList.add('is-added');
				window.setTimeout(function () { cartEl.classList.remove('is-added'); }, 1400);
			});
			window.setTimeout(function () { cartEl.classList.remove('is-busy'); }, 600);
		});
	}

	// тачпад / Magic Mouse: горизонтальний свайп двома пальцями гортає карусель; вертикальний скрол сторінки не чіпаємо
	var wheelAcc = 0;
	var wheelIdle = 0;
	var wheelLock = false;

	root.addEventListener('wheel', function (e) {
		if (Math.abs(e.deltaX) <= Math.abs(e.deltaY)) return;

		e.preventDefault();
		window.clearTimeout(wheelIdle);
		// один жест = один крок: інерція тачпада ще ~1 с шле події, тому після кроку чекаємо паузу 180 мс
		wheelIdle = window.setTimeout(function () { wheelAcc = 0; wheelLock = false; }, 180);

		if (wheelLock) return;

		wheelAcc += e.deltaX;

		if (Math.abs(wheelAcc) > 50) {
			navigate(wheelAcc > 0 ? 'next' : 'prev');
			wheelAcc = 0;
			wheelLock = true;
		}
	}, { passive: false });

	// свайп на телефоні
	// тачпад: горизонтальний жест над секцією гортає категорії (над мінікаруселлю — крутить її)
	sccTrackpad(root, function (k) { go(active + k); }, '[data-scc-mini]');

	var x0 = null;

	// свайп по мінікаруселі крутить її саму, а не слайди
	root.addEventListener('touchstart', function (e) { x0 = e.target.closest && e.target.closest('[data-scc-mini]') ? null : e.touches[0].clientX; }, { passive: true });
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

// Тачпад Mac / Magic Mouse: горизонтальний жест двома пальцями = один крок (інерція ще ~1 с шле події — після кроку чекаємо паузу 180 мс).
// Вертикальний скрол сторінки не чіпаємо. skip — селектор зони, яка має свій обробник (вкладений слайдер).
function sccTrackpad(el, step, skip) {
	var acc = 0, idle = 0, lock = false;

	el.addEventListener('wheel', function (e) {
		if (Math.abs(e.deltaX) <= Math.abs(e.deltaY)) return;
		if (skip && e.target.closest && e.target.closest(skip)) return;

		e.preventDefault();
		window.clearTimeout(idle);
		idle = window.setTimeout(function () { acc = 0; lock = false; }, 180);

		if (lock) return;

		acc += e.deltaX;

		if (Math.abs(acc) > 50) {
			step(acc > 0 ? 1 : -1);
			acc = 0;
			lock = true;
		}
	}, { passive: false });
}

// Секція категорій (data-scc, тест на заміну safemode головної): вкладки 01/02/03, стрілки ←/→ коли секція на екрані, свайп.
(function () {
	var root = document.querySelector('[data-scc]');

	if (!root) return;

	var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-scc-tab]'));
	var slides = Array.prototype.slice.call(root.querySelectorAll('[data-scc-slide]'));
	var ghosts = Array.prototype.slice.call(root.querySelectorAll('[data-scc-ghost]'));
	var count = slides.length;
	var active = 0;

	if (count < 2) return;

	function go(i) {
		i = (i + count) % count;

		if (i === active) return;
		active = i;

		slides.forEach(function (slide, k) {
			var on = k === i;

			slide.classList.toggle('is-active', on);
			slide.setAttribute('aria-hidden', on ? 'false' : 'true');
			Array.prototype.forEach.call(slide.querySelectorAll('.scc__more, [data-scc-mini-item], [data-scc-mini-cart]'), function (a) { a.tabIndex = on ? 0 : -1; });
		});
		tabs.forEach(function (tab, k) {
			tab.classList.toggle('is-active', k === i);
			tab.setAttribute('aria-selected', k === i ? 'true' : 'false');
		});
		ghosts.forEach(function (g, k) { g.classList.toggle('is-active', k === i); });
	}

	tabs.forEach(function (tab, k) {
		tab.addEventListener('click', function () { go(k); });
	});

	var visible = false;

	if ('IntersectionObserver' in window) {
		new IntersectionObserver(function (entries) { visible = entries[0].intersectionRatio > .5; }, { threshold: [0, .5, 1] }).observe(root);
	}

	document.addEventListener('keydown', function (e) {
		if (!visible || e.defaultPrevented || /input|textarea|select/i.test((e.target && e.target.tagName) || '')) return;
		if (e.key === 'ArrowRight') { go(active + 1); if (root.contains(document.activeElement) && document.activeElement.hasAttribute('data-scc-tab')) tabs[active].focus(); }
		if (e.key === 'ArrowLeft') { go(active - 1); if (root.contains(document.activeElement) && document.activeElement.hasAttribute('data-scc-tab')) tabs[active].focus(); }
	});

	// тачпад: горизонтальний жест над секцією гортає категорії (над мінікаруселлю — крутить її)
	sccTrackpad(root, function (k) { go(active + k); }, '[data-scc-mini]');

	var x0 = null;

	// свайп по мінікаруселі крутить її саму, а не слайди
	root.addEventListener('touchstart', function (e) { x0 = e.target.closest && e.target.closest('[data-scc-mini]') ? null : e.touches[0].clientX; }, { passive: true });
	root.addEventListener('touchend', function (e) {
		if (x0 === null) return;

		var dx = e.changedTouches[0].clientX - x0;

		x0 = null;

		if (Math.abs(dx) > 50) go(dx < 0 ? active + 1 : active - 1);
	}, { passive: true });
})();

// Мінікарусель товарів у слайді секції категорій (data-scc-mini): медальйони по колу, передній — внизу.
// Клік по бічному медальйону не веде на товар — повертає його вперед, під ним назва, ціна й «До кошика»;
// клік по передньому (фото або назва) — звичайне посилання на сторінку товару.
// Сама крутиться кожні 3,2 с, лише поки людина нічого не чіпала, слайд активний і на екрані; трекпад, свайп, стрілки на фокусі — вручну.
(function () {
	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	Array.prototype.forEach.call(document.querySelectorAll('[data-scc-mini]'), function (mini) {
		var items = Array.prototype.slice.call(mini.querySelectorAll('[data-scc-mini-item]'));
		var cap = mini.querySelector('[data-scc-mini-cap]');
		var nameEl = mini.querySelector('[data-scc-mini-name]');
		var priceEl = mini.querySelector('[data-scc-mini-price]');
		var cartEl = mini.querySelector('[data-scc-mini-cart]');
		var slide = mini.closest('[data-scc-slide]');
		var media = slide ? slide.querySelector('[data-scc-media]') : null;
		var mediaImg = media ? media.querySelector('img') : null;
		var n = items.length;
		var front = 0;
		var touched = false;
		var hover = false;
		var seen = !('IntersectionObserver' in window);

		if (!n) return;

		function render(first) {
			items.forEach(function (item, i) {
				var d = (i - front + n) % n;

				if (d > n / 2) d -= n;

				var a = d * 2 * Math.PI / n;

				item.style.setProperty('--sin', Math.sin(a).toFixed(4));
				item.style.setProperty('--cos', Math.cos(a).toFixed(4));
				item.style.setProperty('--depth', ((1 + Math.cos(a)) / 2).toFixed(4));
				item.style.zIndex = 10 - Math.abs(d);
				item.classList.toggle('is-front', d === 0);
			});

			if (first) return;

			var cur = items[front];

			// велике фото слайда — обраний товар (вирізка); без вирізки — фото категорії
			if (media && mediaImg) {
				var big = cur.getAttribute('data-big');
				var src = big || media.getAttribute('data-fallback');

				if (src && mediaImg.getAttribute('src') !== src) {
					media.classList.add('is-swap');
					var pre = new Image();
					pre.onload = pre.onerror = function () {
						window.setTimeout(function () {
							mediaImg.src = src;
							media.href = big ? cur.href : media.getAttribute('data-fallback-href');
							media.classList.remove('is-swap');
						}, 220);
					};
					pre.src = src;
				}
			}

			cap.classList.add('is-swap');
			window.setTimeout(function () {
				nameEl.textContent = cur.getAttribute('data-name');
				nameEl.href = cur.href;
				priceEl.textContent = cur.getAttribute('data-price');
				cartEl.setAttribute('data-id', cur.getAttribute('data-id'));
				cartEl.setAttribute('data-min', cur.getAttribute('data-min'));
				setCart(cur.hasAttribute('data-in-cart'));
				cap.classList.remove('is-swap');
			}, 260);
		}

		// два стани кнопки-кошика: «додати» / «у кошику» (стан живе на медальйоні — data-in-cart)
		function setCart(added) {
			cartEl.classList.toggle('is-added', added);
			var label = cartEl.getAttribute(added ? 'data-label-added' : 'data-label-add') || '';
			cartEl.setAttribute('aria-label', label);
			cartEl.title = label;
		}

		function to(i) { i = (i + n) % n; if (i === front) return; front = i; render(); }
		function stop() { touched = true; }

		render(true);

		if (n < 2) return;

		items.forEach(function (item, i) {
			item.addEventListener('click', function (e) {
				if (i === front) return; // передній — на сторінку товару
				e.preventDefault();
				stop();
				to(i);
			});
			// фокус клавіатурою — повертаємо медальйон уперед
			item.addEventListener('focus', function () { if (item.matches(':focus-visible')) { stop(); to(i); } }); // лише клавіатура: клік мишею теж дає фокус
		});

		mini.addEventListener('keydown', function (e) {
			if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
			e.preventDefault();
			e.stopPropagation(); // стрілки на фокусі каруселі не гортають категорії
			stop();
			to(front + (e.key === 'ArrowRight' ? 1 : -1));
			items[front].focus();
		});

		// кошик-іконка: не в кошику — штатний cart.add (common.js: тост, лічильник у шапці); уже в кошику — перехід у кошик
		cartEl.addEventListener('click', function () {
			var id = cartEl.getAttribute('data-id');

			stop();
			if (!id) return;
			if (cartEl.classList.contains('is-added')) { window.location.href = 'index.php?route=checkout/cart'; return; }
			if (typeof window.cart === 'undefined') return;

			cartEl.classList.add('is-busy');
			window.cart.add(id, cartEl.getAttribute('data-min') || 1, function () {
				items.forEach(function (item) { if (item.getAttribute('data-id') === id) item.setAttribute('data-in-cart', ''); });
				setCart(true);
			});
			window.setTimeout(function () { cartEl.classList.remove('is-busy'); }, 600);
		});

		mini.addEventListener('mouseenter', function () { hover = true; });
		mini.addEventListener('mouseleave', function () { hover = false; });

		if (!seen) new IntersectionObserver(function (e) { seen = e[0].isIntersecting; }).observe(mini);

		if (!reduced) {
			window.setInterval(function () {
				if (touched || hover || !seen || document.hidden || mini.contains(document.activeElement)) return;
				if (slide && !slide.classList.contains('is-active')) return;
				to(front + 1);
			}, 3200);
		}

		// тачпад і свайп
		sccTrackpad(mini, function (k) { stop(); to(front + k); });

		var x0 = null;

		mini.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		mini.addEventListener('touchend', function (e) {
			if (x0 === null) return;

			var dx = e.changedTouches[0].clientX - x0;

			x0 = null;

			if (Math.abs(dx) > 30) { stop(); to(front + (dx < 0 ? 1 : -1)); }
		}, { passive: true });
	});
})();
