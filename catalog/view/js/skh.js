// Скрол-хедер тестової сторінки (product/showcase3d): 3D-модель шокера (three.js + GLB) у закріпленій секції.
// Прогрес закріплення p 0..1 → безперервний індекс картки s = p·(N−1); поза моделі — між позами сусідніх карток,
// картка на екрані — найближча до s. Модель завжди у вільній від картки половині; перехід іде дугою (відхід углиб і підйом),
// у стоянці модель «дихає», на курсор ледь повертається, на кроках — розряд між електродами.
// ПК: один жест колеса/тачпада = один крок (перехід по часу), інерція тачпада ковтається; вгору з першої і вниз з останньої
// картки — звичайний скрол. Телефон: модель зверху, картка знизу, усе за скролом. Без JS і при reduced-motion — постер і картки.
(() => {
	const host = document.querySelector('[data-skh]');

	if (!host || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

	const DESK = matchMedia('(min-width: 901px)').matches;
	const FINE = matchMedia('(hover: hover) and (pointer: fine)').matches;
	const cards = [...host.querySelectorAll('.skh-card')];
	const dots = [...host.querySelectorAll('.skh__dots li')];
	const N = cards.length;
	const SIDE = cards.map(c => c.dataset.pos);
	const sticky = host.querySelector('.skh__sticky');
	const canvas = host.querySelector('.skh__c');
	const hint = host.querySelector('.skh__hint');
	const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
	const lerp = (a, b, k) => a + (b - a) * k;
	const ease = x => 0.5 - Math.cos(Math.PI * clamp(x)) / 2;
	const damp = (lambda, dt) => 1 - Math.exp(-lambda * dt);
	const RAD = Math.PI / 180;

	host.classList.add('is-on');
	host.style.setProperty('--skh-n', N);

	// шапка сайту fixed — закріплення під нею
	const header = document.querySelector('.header');
	const setTop = () => host.style.setProperty('--skh-top', (header ? header.offsetHeight : 0) + 'px');
	setTop();

	// ── пози моделі на кроках (модель стоїть електродами вгору; спершу оберт yaw навколо своєї осі, потім нахил pitch
	// верхом до глядача, потім крен roll у площині екрана — верх хилиться до картки). s — масштаб (поза 2 у ракурсі
	// «коротшає», тому більша), arc — сила розряду. Звірено рендерами: 3/4 з червоною кнопкою → голова з електродами
	// на глядача → діагональний профіль (довжина) → 3/4 з іншого боку
	const POSES = [
		{ pitch: 20, yaw: 55, roll: -10, s: 1, arc: 0.55 },
		{ pitch: 60, yaw: 25, roll: 8, s: 1.24, arc: 1 },
		{ pitch: 8, yaw: 95, roll: -16, s: 1.06, arc: 1.35 },
		{ pitch: 22, yaw: 150, roll: 10, s: 1.02, arc: 0.75 }
	];
	const pose = i => POSES[i % POSES.length];
	// центр моделі по X (частка видимої ширини від центру): з протилежного від картки боку; телефон — по центру
	const X_OFF = 0.2;
	const poseX = i => DESK ? (SIDE[i] === 'l' ? X_OFF : -X_OFF) : 0;

	// ── прогрес закріплення
	let start = 0, end = 1;
	const measure = () => {
		const top = parseFloat(getComputedStyle(host).getPropertyValue('--skh-top')) || 0;
		start = scrollY + host.getBoundingClientRect().top - top;
		end = start + Math.max(1, host.offsetHeight - sticky.offsetHeight);
	};
	measure();
	addEventListener('resize', () => { setTop(); measure(); });
	addEventListener('load', measure, { once: true });
	const progress = () => clamp((scrollY - start) / (end - start));

	// ── курсор (ПК): модель трохи повертається й зсувається слідом
	const ptr = { x: 0, y: 0, tx: 0, ty: 0 };
	if (FINE) {
		sticky.addEventListener('pointermove', e => {
			const r = sticky.getBoundingClientRect();
			ptr.tx = clamp(((e.clientX - r.left) / r.width) * 2 - 1, -1, 1);
			ptr.ty = clamp(((e.clientY - r.top) / r.height) * 2 - 1, -1, 1);
		}, { passive: true });
		sticky.addEventListener('pointerleave', () => { ptr.tx = 0; ptr.ty = 0; }, { passive: true });
	}

	// ── сцена (three.js вантажиться модулем; до готовності видно лише фон і картки)
	let S = null;
	const interact = { off: () => {} };
	(async () => {
		const base = host.dataset.three;
		const THREE = await import(base + 'three.module.min.js');
		const { GLTFLoader } = await import(base + 'addons/loaders/GLTFLoader.js');
		const { RoomEnvironment } = await import(base + 'addons/environments/RoomEnvironment.js');
		const { MeshoptDecoder } = await import(base + 'addons/libs/meshopt_decoder.module.js');

		const r = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
		// щільність ≤ 1.5: канва на весь екран, на ретіні з 2× відеокарта не встигає рівно 60 fps, а на око різниці нема
		r.setPixelRatio(Math.min(devicePixelRatio || 1, 1.5));
		r.outputColorSpace = THREE.SRGBColorSpace;
		r.toneMapping = THREE.ACESFilmicToneMapping;
		r.toneMappingExposure = 1.15;

		const scene = new THREE.Scene();
		scene.environment = new THREE.PMREMGenerator(r).fromScene(new RoomEnvironment(), 0.04).texture;
		const FOV = 34, DIST = 7;
		const cam = new THREE.PerspectiveCamera(FOV, 1, 0.1, 60);
		cam.position.set(0, 0, DIST); cam.lookAt(0, 0, 0);
		scene.add(new THREE.AmbientLight(0xffffff, 0.4));
		const key = new THREE.DirectionalLight(0xffffff, 2.4); key.position.set(3, 4, 5); scene.add(key);
		const rim = new THREE.DirectionalLight(0xc5ff24, 1.2); rim.position.set(-4, 2, -3); scene.add(rim);
		const rim2 = new THREE.DirectionalLight(0x7fb7ff, 1.1); rim2.position.set(4, -2, -2); scene.add(rim2);
		const arcLight = new THREE.PointLight(0xdcff5a, 0, 3, 1.8); scene.add(arcLight);

		// pivot — поза й позиція; upright ставить модель електродами вгору; holder — масштаб і розворот переду
		const pivot = new THREE.Group(); pivot.rotation.order = 'ZXY'; scene.add(pivot);
		const upright = new THREE.Group(); upright.rotation.z = Math.PI / 2; pivot.add(upright);

		// світла пляма під моделлю (лайм бренду), йде за моделлю, але не крутиться
		const glowTex = (() => {
			const cv = document.createElement('canvas'); cv.width = cv.height = 128; const x = cv.getContext('2d');
			const g = x.createRadialGradient(64, 64, 0, 64, 64, 64);
			g.addColorStop(0, 'rgba(197,255,36,.32)'); g.addColorStop(0.35, 'rgba(197,255,36,.12)'); g.addColorStop(0.7, 'rgba(197,255,36,.03)'); g.addColorStop(1, 'rgba(197,255,36,0)');
			x.fillStyle = g; x.fillRect(0, 0, 128, 128); const t = new THREE.CanvasTexture(cv); t.colorSpace = THREE.SRGBColorSpace; return t;
		})();
		const floor = new THREE.Sprite(new THREE.SpriteMaterial({ map: glowTex, transparent: true, opacity: 0.35, depthWrite: false, blending: THREE.AdditiveBlending }));
		floor.scale.set(2.6, 0.7, 1); scene.add(floor);

		let visH = 1, visW = 1, baseScale = 1;
		const resize = () => {
			const w = canvas.clientWidth, h = canvas.clientHeight;
			if (!w || !h) return;
			r.setSize(w, h, false); cam.aspect = w / h; cam.updateProjectionMatrix();
			visH = 2 * DIST * Math.tan(FOV * RAD / 2); visW = visH * cam.aspect;
			// висота моделі: ПК ~62 % сцени, телефон ~42 % (картка знизу)
			baseScale = (DESK ? 0.62 : 0.42) * visH / 2.05;
		};
		new ResizeObserver(resize).observe(canvas); resize();

		// модель: перед (електроди) — по −X у файлі, довжина 2.05 одиниці; координати електродів звірені в shokers3d.js
		const G = { electrodes: [[-0.95, -0.005, 0.125], [-0.95, -0.005, -0.135]], fit: 2.05, arcAmp: 0.2 };
		const gltf = await new Promise((res, rej) => { const l = new GLTFLoader(); l.setMeshoptDecoder(MeshoptDecoder); l.load(host.dataset.model, res, undefined, rej); });
		const root = gltf.scene;
		root.traverse(o => {
			if (!o.isMesh) return;
			o.material.side = THREE.FrontSide; o.material.envMapIntensity = 0.9;
			if ('roughness' in o.material) o.material.roughness = Math.min(1, o.material.roughness + 0.05);
			o.frustumCulled = false;
		});
		const box = new THREE.Box3().setFromObject(root), size = box.getSize(new THREE.Vector3()), c = box.getCenter(new THREE.Vector3());
		root.position.sub(c);
		const holder = new THREE.Group(); holder.add(root); holder.scale.setScalar(G.fit / Math.max(size.x, 1e-3)); holder.rotation.y = Math.PI;
		upright.add(holder);
		const V = a => new THREE.Vector3(a[0] - c.x, a[1] - c.y, a[2] - c.z);
		const electrodes = G.electrodes.map(V);

		// ── дуга розряду: набір готових форм (ламані трубки) у координатах моделі — дуга рухається разом із моделлю,
		// а в кадрі лише перемикається форма. Нічого не створюється під час анімації: ні геометрій, ні векторів (без пауз GC)
		const coreMat = new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.95, depthWrite: false, blending: THREE.AdditiveBlending });
		const glowMat = new THREE.MeshBasicMaterial({ color: 0xc5ff24, transparent: true, opacity: 0.32, depthWrite: false, blending: THREE.AdditiveBlending });
		const branchMat = glowMat.clone(); branchMat.opacity = 0.28;
		const UP = new THREE.Vector3(0, 1, 0), RIGHT = new THREE.Vector3(1, 0, 0), OUT = new THREE.Vector3(-1, 0, 0);
		const jagged = (a, b, seg, amp, bias) => {
			const pts = [], dir = b.clone().sub(a), len = dir.length(); dir.normalize();
			const u = new THREE.Vector3().crossVectors(dir, Math.abs(dir.y) < 0.9 ? UP : RIGHT).normalize(), w = new THREE.Vector3().crossVectors(dir, u);
			for (let i = 0; i <= seg; i++) {
				const t = i / seg, env = Math.sin(t * Math.PI), p = a.clone().lerp(b, t);
				p.addScaledVector(u, (Math.random() - 0.5 + (bias ? bias.x : 0)) * amp * env * len).addScaledVector(w, (Math.random() - 0.5 + (bias ? bias.y : 0)) * amp * env * len);
				p.addScaledVector(OUT, (0.25 + Math.random() * 0.35) * amp * env * len * 2);
				pts.push(p);
			}
			return pts;
		};
		const tubeGeo = (pts, radius) => new THREE.TubeGeometry(new THREE.CatmullRomCurve3(pts), pts.length * 2, radius, 5, false);
		const hs = holder.scale.x, amp = G.arcAmp;
		const FORMS = Array.from({ length: 12 }, () => {
			const main = jagged(electrodes[0], electrodes[1], 14, amp * (0.85 + Math.random() * 0.4));
			const k = 4 + Math.floor(Math.random() * 6);
			return {
				core: tubeGeo(main, 0.0055 / hs),
				glow: tubeGeo(main, 0.02 * (0.8 + Math.random() * 0.4) / hs),
				branch: tubeGeo(jagged(main[k], main[Math.min(main.length - 1, k + 3 + Math.floor(Math.random() * 3))], 6, amp * 1.6, { x: Math.random() - 0.5, y: Math.random() - 0.5 }), 0.012 / hs)
			};
		});
		const core = new THREE.Mesh(FORMS[0].core, coreMat), glow = new THREE.Mesh(FORMS[0].glow, glowMat), branch = new THREE.Mesh(FORMS[0].branch, branchMat);
		[core, glow, branch].forEach(m => { m.visible = false; m.frustumCulled = false; root.add(m); });
		const midLocal = electrodes[0].clone().lerp(electrodes[1], 0.5), mid = new THREE.Vector3();
		let form = 0;
		const arc = power => {
			form = (form + 1 + Math.floor(Math.random() * (FORMS.length - 1))) % FORMS.length;
			const F = FORMS[form];
			core.geometry = F.core; glow.geometry = F.glow; branch.geometry = F.branch;
			glow.scale.setScalar(0.9 + power * 0.15);
			root.updateMatrixWorld(true);
			root.localToWorld(mid.copy(midLocal));
			arcLight.position.copy(mid); arcLight.intensity = (0.9 + Math.random() * 1.6) * power;
			return mid;
		};
		const hideArc = () => { core.visible = glow.visible = branch.visible = false; arcLight.intensity = 0; };

		// ── іскри
		const MAX = DESK ? 160 : 60, sGeo = new THREE.BufferGeometry(), sPos = new Float32Array(MAX * 3), sA = new Float32Array(MAX);
		sGeo.setAttribute('position', new THREE.BufferAttribute(sPos, 3)); sGeo.setAttribute('alpha', new THREE.BufferAttribute(sA, 1));
		const sparks = new THREE.Points(sGeo, new THREE.ShaderMaterial({
			transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, uniforms: { col: { value: new THREE.Color(0xd9ff6a) } },
			vertexShader: 'attribute float alpha;varying float va;void main(){va=alpha;vec4 mv=modelViewMatrix*vec4(position,1.);gl_PointSize=(6.+10.*alpha)*(300./-mv.z)*.012;gl_Position=projectionMatrix*mv;}',
			fragmentShader: 'varying float va;uniform vec3 col;void main(){vec2 p=gl_PointCoord-.5;float d=length(p);if(d>.5)discard;float k=smoothstep(.5,.05,d);gl_FragColor=vec4(mix(col,vec3(1.),k*.8),va*k);}'
		}));
		sparks.frustumCulled = false; scene.add(sparks);
		const parts = Array.from({ length: MAX }, () => ({ life: 0, p: new THREE.Vector3(), v: new THREE.Vector3() }));
		let pc = 0;
		const emit = (at, n, speed) => {
			for (let k = 0; k < n; k++) {
				const q = parts[pc]; pc = (pc + 1) % MAX;
				q.p.copy(at); q.v.set(Math.random() - 0.5, Math.random() - 0.3, Math.random() - 0.5).normalize().multiplyScalar(speed * (0.5 + Math.random()));
				q.life = 0.35 + Math.random() * 0.4;
			}
		};

		// ── звук (лише після дії користувача): клац кнопки й тріск розряду, поки кнопку натиснуто. Вимкнений звук
		// на головній (кнопка в 3D-блоці, sessionStorage s3dSound=0) діє і тут
		const snd = (() => {
			let ac = null, nb = null, live = null;
			const muted = () => { try { return sessionStorage.getItem('s3dSound') === '0'; } catch (er) { return false; } };
			const ctx = () => { ac = ac || new (window.AudioContext || window.webkitAudioContext)(); if (ac.state === 'suspended') ac.resume(); return ac; };
			const noise = () => {
				if (nb) return nb;
				const sr = ac.sampleRate, n = Math.floor(sr * 1.6); nb = ac.createBuffer(1, n, sr);
				const d = nb.getChannelData(0); let env = 0;
				for (let i = 0; i < n; i++) { if (Math.random() < 0.004) env = 0.5 + Math.random() * 0.5; env *= 0.9975; d[i] = (Math.random() * 2 - 1) * (0.2 + env * 0.8); }
				return nb;
			};
			return {
				tick(v) {
					if (muted()) return;
					try {
						const a = ctx(), tt = a.currentTime, o = a.createOscillator(), g = a.createGain();
						o.type = 'square'; o.frequency.setValueAtTime(v > 0.8 ? 2400 : 1700, tt); o.frequency.exponentialRampToValueAtTime(600, tt + 0.03);
						g.gain.setValueAtTime(0.09 * v, tt); g.gain.exponentialRampToValueAtTime(0.0001, tt + 0.04);
						o.connect(g).connect(a.destination); o.start(tt); o.stop(tt + 0.05);
					} catch (er) { /* без звуку */ }
				},
				start() {
					if (live || muted()) return;
					try {
						const a = ctx(), tt = a.currentTime;
						const src = a.createBufferSource(); src.buffer = noise(); src.loop = true;
						const hp = a.createBiquadFilter(); hp.type = 'highpass'; hp.frequency.value = 1400;
						const g = a.createGain(); g.gain.setValueAtTime(0.0001, tt); g.gain.exponentialRampToValueAtTime(0.3, tt + 0.03);
						src.connect(hp).connect(g).connect(a.destination);
						const o = a.createOscillator(); o.type = 'sawtooth'; o.frequency.value = 96;
						const og = a.createGain(); og.gain.setValueAtTime(0.0001, tt); og.gain.exponentialRampToValueAtTime(0.045, tt + 0.04);
						o.connect(og).connect(a.destination); src.start(tt); o.start(tt);
						live = { src, o, g, og };
					} catch (er) { live = null; }
				},
				stop() {
					if (!live) return;
					const tt = ac.currentTime, L = live; live = null;
					[L.g, L.og].forEach(n => { n.gain.cancelScheduledValues(tt); n.gain.setValueAtTime(n.gain.value, tt); n.gain.setTargetAtTime(0.0001, tt, 0.03); });
					L.src.stop(tt + 0.25); L.o.stop(tt + 0.25);
				}
			};
		})();

		// ── інтерактив: драг крутить модель (відпустив — інерція, потім повертається в позу кроку), червона кнопка —
		// справжній вмикач: натиснув і тримаєш — розряд, поки тримаєш; коротке натискання фіксує розряд на кілька секунд
		// (повторне — вимикає). Кнопка — трикутники моделі з червоним кольором текстури, винесені в окрему сітку
		const U = { yaw: 0, pitch: 0, vy: 0, vp: 0, idle: 9 };
		const BT = { mesh: null, owner: null, c: new THREE.Vector3(), n: new THREE.Vector3(), r: 0, depth: 0, bp: 1, bv: 0, em: 0 };
		const btnW = new THREE.Vector3(), btnNW = new THREE.Vector3(), toCam = new THREE.Vector3();
		let on = false, latch = 0, holding = false, wasLatched = false, downT = 0, kick = 0, hover = null, facing = false, btnRW = 0, everPressed = false;
		const setOn = v => { if (v === on) return; on = v; v ? snd.start() : snd.stop(); };

		// невидима коробка-«тіло» для влучання курсором (рейкаст по 12 трикутниках, а не по всій моделі)
		const proxy = new THREE.Mesh(new THREE.BoxGeometry(size.x * 0.96, size.y * 0.9, size.z * 0.9), new THREE.MeshBasicMaterial());
		proxy.visible = false; holder.add(proxy);

		// кільце-підказка біля кнопки: пульсує, доки кнопку ще не натискали
		const ringTex = (() => {
			const cv = document.createElement('canvas'); cv.width = cv.height = 128; const x = cv.getContext('2d');
			x.strokeStyle = 'rgba(197,255,36,1)'; x.lineWidth = 7; x.shadowColor = 'rgba(197,255,36,.9)'; x.shadowBlur = 14;
			x.beginPath(); x.arc(64, 64, 44, 0, Math.PI * 2); x.stroke();
			const tx = new THREE.CanvasTexture(cv); tx.colorSpace = THREE.SRGBColorSpace; return tx;
		})();
		const ring = new THREE.Sprite(new THREE.SpriteMaterial({ map: ringTex, transparent: true, opacity: 0, depthTest: false, depthWrite: false, blending: THREE.AdditiveBlending }));
		ring.renderOrder = 10; ring.visible = false; scene.add(ring);
		// червоне сяйво кнопки, коли вона ввімкнена
		const redTex = (() => {
			const cv = document.createElement('canvas'); cv.width = cv.height = 64; const x = cv.getContext('2d');
			const g = x.createRadialGradient(32, 32, 0, 32, 32, 32); g.addColorStop(0, 'rgba(255,60,40,.9)'); g.addColorStop(0.4, 'rgba(255,40,20,.25)'); g.addColorStop(1, 'rgba(255,40,20,0)');
			x.fillStyle = g; x.fillRect(0, 0, 64, 64); const tx = new THREE.CanvasTexture(cv); tx.colorSpace = THREE.SRGBColorSpace; return tx;
		})();
		const redGlow = new THREE.Sprite(new THREE.SpriteMaterial({ map: redTex, transparent: true, opacity: 0, depthWrite: false, blending: THREE.AdditiveBlending }));
		redGlow.renderOrder = 9; redGlow.visible = false; scene.add(redGlow);

		const findButton = () => {
			let M = null, most = 0;
			root.traverse(o => { if (o.isMesh && o.material.map && o.geometry.attributes.uv && o.geometry.attributes.position.count > most) { most = o.geometry.attributes.position.count; M = o; } });
			if (!M || !M.material.map.image) return;
			const W = 512, cv = document.createElement('canvas'); cv.width = cv.height = W;
			const cx = cv.getContext('2d', { willReadFrequently: true }); cx.drawImage(M.material.map.image, 0, 0, W, W);
			const px = cx.getImageData(0, 0, W, W).data;
			const g = M.geometry, P = g.attributes.position, NA = g.attributes.normal, UVA = g.attributes.uv, I = g.index;
			const T = (I ? I.count : P.count) / 3, vi = k => I ? I.getX(k) : k;
			const isRed = (u, v) => {
				u -= Math.floor(u); v -= Math.floor(v);
				const i = (Math.min(W - 1, v * W | 0) * W + Math.min(W - 1, u * W | 0)) * 4, R = px[i], Gc = px[i + 1], Bc = px[i + 2];
				return R > 140 && Gc < 95 && Bc < 95 && R > Gc * 2.2;
			};
			const a = new THREE.Vector3(), b = new THREE.Vector3(), c3 = new THREE.Vector3(), e1 = new THREE.Vector3(), e2 = new THREE.Vector3();
			const red = [];
			for (let t3 = 0; t3 < T; t3++) {
				const ia = vi(t3 * 3), ib = vi(t3 * 3 + 1), ic = vi(t3 * 3 + 2);
				if (!isRed((UVA.getX(ia) + UVA.getX(ib) + UVA.getX(ic)) / 3, (UVA.getY(ia) + UVA.getY(ib) + UVA.getY(ic)) / 3)) continue;
				a.fromBufferAttribute(P, ia); b.fromBufferAttribute(P, ib); c3.fromBufferAttribute(P, ic);
				e1.subVectors(b, a); e2.subVectors(c3, a); const n = new THREE.Vector3().crossVectors(e1, e2), ar = n.length() / 2;
				if (!ar) continue;
				red.push({ ia, ib, ic, ar, n, p: a.clone().add(b).add(c3).divideScalar(3) });
			}
			if (red.length < 6) return;
			g.computeBoundingBox(); const len = g.boundingBox.getSize(new THREE.Vector3()).length();
			// найщільніше скупчення червоного (сама кнопка), дрібні червоні цятки деінде відкидаються
			const R0 = 0.05 * len, probe = red.length > 1500 ? red.filter((_, i) => i % Math.ceil(red.length / 1500) === 0) : red;
			let best = null, bestA = 0;
			probe.forEach(q => { let s = 0; red.forEach(o => { if (o.p.distanceToSquared(q.p) < R0 * R0) s += o.ar; }); if (s > bestA) { bestA = s; best = q.p; } });
			const keep = red.filter(o => o.p.distanceTo(best) < R0 * 2);
			let area = 0; const cen = new THREE.Vector3(), fn = new THREE.Vector3(), vn = new THREE.Vector3();
			keep.forEach(o => { area += o.ar; cen.addScaledVector(o.p, o.ar); fn.add(o.n); if (NA) [o.ia, o.ib, o.ic].forEach(k => vn.add(a.fromBufferAttribute(NA, k))); });
			cen.divideScalar(area); fn.normalize();
			if (NA && vn.lengthSq() && fn.dot(vn) < 0) fn.negate();
			// окрема сітка кнопки поверх тієї самої ділянки (оригінал лишається під нею — щілин при натисканні нема)
			const pos = new Float32Array(keep.length * 9), nor = new Float32Array(keep.length * 9), uv = new Float32Array(keep.length * 6);
			keep.forEach((o, j) => [o.ia, o.ib, o.ic].forEach((k, m) => {
				const q = j * 3 + m;
				pos[q * 3] = P.getX(k); pos[q * 3 + 1] = P.getY(k); pos[q * 3 + 2] = P.getZ(k);
				if (NA) { nor[q * 3] = NA.getX(k); nor[q * 3 + 1] = NA.getY(k); nor[q * 3 + 2] = NA.getZ(k); }
				uv[q * 2] = UVA.getX(k); uv[q * 2 + 1] = UVA.getY(k);
			}));
			const bg = new THREE.BufferGeometry();
			bg.setAttribute('position', new THREE.BufferAttribute(pos, 3)); bg.setAttribute('uv', new THREE.BufferAttribute(uv, 2));
			if (NA) bg.setAttribute('normal', new THREE.BufferAttribute(nor, 3)); else bg.computeVertexNormals();
			const bm = M.material.clone();
			bm.emissive = new THREE.Color(0xffffff); bm.emissiveMap = M.material.map; bm.emissiveIntensity = 0;
			bm.polygonOffset = true; bm.polygonOffsetFactor = -2; bm.polygonOffsetUnits = -2;
			const mesh = new THREE.Mesh(bg, bm); mesh.frustumCulled = false; M.add(mesh);
			Object.assign(BT, { mesh, owner: M, c: cen, n: fn, r: Math.sqrt(area / Math.PI), depth: 0.009 * len });
		};

		const rc = new THREE.Raycaster(), ndc = new THREE.Vector2(), hits = [];
		const hitTest = (x, y) => {
			const bx = canvas.getBoundingClientRect();
			ndc.set((x - bx.left) / bx.width * 2 - 1, -((y - bx.top) / bx.height) * 2 + 1);
			rc.setFromCamera(ndc, cam);
			// кнопка: промінь проходить біля її центру (з запасом — кнопка дрібна), і вона дивиться на глядача
			if (BT.mesh && facing && rc.ray.distanceToPoint(btnW) < Math.max(btnRW * 1.7, 0.05)) return 'btn';
			hits.length = 0;
			return rc.intersectObject(proxy, false, hits).length ? 'body' : null;
		};
		const skip = el => el.closest('.skh-card, a, button, input, .skh__dots');
		const drag = { on: false, id: -1, x: 0, y: 0, x0: 0, y0: 0, t: 0, moved: false, what: null };
		let hx = -1, hy = -1, hoverOk = false;

		sticky.addEventListener('pointermove', e => {
			hx = e.clientX; hy = e.clientY; hoverOk = e.pointerType === 'mouse' && !skip(e.target);
			if (!drag.on || e.pointerId !== drag.id) return;
			const dx = e.clientX - drag.x, dy = e.clientY - drag.y, now = performance.now(), dtm = Math.max(8, now - drag.t) / 1000;
			drag.x = e.clientX; drag.y = e.clientY; drag.t = now;
			if (!drag.moved && Math.hypot(e.clientX - drag.x0, e.clientY - drag.y0) > 6) {
				drag.moved = true;
				// потягнув з кнопки — це вже не натискання
				if (drag.what === 'btn') { holding = false; if (!wasLatched) setOn(false); }
			}
			if (!drag.moved) return;
			U.yaw += dx * 0.45; U.pitch = clamp(U.pitch + dy * 0.3, -40, 40);
			U.vy = clamp(lerp(U.vy, dx * 0.45 / dtm, 0.5), -720, 720); U.vp = clamp(lerp(U.vp, dy * 0.3 / dtm, 0.5), -160, 160); U.idle = 0;
		}, { passive: true });
		sticky.addEventListener('pointerleave', () => { hoverOk = false; }, { passive: true });

		sticky.addEventListener('pointerdown', e => {
			if (!S || (e.pointerType === 'mouse' && e.button !== 0) || skip(e.target)) return;
			const what = hitTest(e.clientX, e.clientY);
			// мишею — тільки по моделі; пальцем — будь-де на сцені (горизонтальний свайп крутить, вертикальний гортає)
			if (!what && e.pointerType === 'mouse') return;
			Object.assign(drag, { on: true, id: e.pointerId, x: e.clientX, y: e.clientY, x0: e.clientX, y0: e.clientY, t: performance.now(), moved: false, what });
			U.vy = U.vp = 0;
			if (e.pointerType === 'mouse') e.preventDefault();
			try { sticky.setPointerCapture(e.pointerId); } catch (er) { /* */ }
			if (what === 'btn') {
				wasLatched = latch > 0; holding = true; downT = performance.now(); kick = 1; everPressed = true;
				if (!wasLatched) setOn(true);
				snd.tick(1);
			}
		});
		const up = (e, cancel) => {
			if (!drag.on || e.pointerId !== drag.id) return;
			drag.on = false;
			if (drag.what === 'btn' && holding) {
				holding = false;
				const held = performance.now() - downT;
				if (wasLatched) { latch = 0; setOn(false); }
				else if (held < 320 && !cancel) latch = 3.2;
				else setOn(false);
				snd.tick(0.7);
			} else if (!drag.moved && !cancel && drag.what === 'body') {
				// клік по корпусу — короткий розряд і поштовх
				burst = Math.max(burst, 0.32); burstPow = 1.15; kick = 0.6; U.vy += (Math.random() > 0.5 ? 1 : -1) * 140; U.idle = 0;
			}
		};
		sticky.addEventListener('pointerup', e => up(e, false));
		sticky.addEventListener('pointercancel', e => up(e, true));
		interact.off = () => { holding = false; latch = 0; setOn(false); drag.on = false; };

		// ── кадр сцени: i0/k — сегмент між позами й частка переходу (0..1), moving — чи йде перехід
		let en = 0, burst = 0, burstPow = 1, nextBurst = 1.2, lastCard = -1, t = 0;
		S = (i0, k, cardIdx, moving, dt) => {
			t += dt;
			en = Math.min(1, en + dt / 1.3);
			const e = 1 - Math.pow(1 - en, 3);
			const i1 = Math.min(N - 1, i0 + 1), A = pose(i0), B = pose(i1);
			const arcK = Math.sin(Math.PI * k);
			ptr.x += (ptr.tx - ptr.x) * damp(7, dt); ptr.y += (ptr.ty - ptr.y) * damp(7, dt);

			// драг: інерція після відпускання, далі пружно назад у позу кроку (до найближчого повного оберту)
			if (cardIdx !== lastCard && lastCard >= 0) U.idle = Math.max(U.idle, 1.4);
			if (!drag.on) {
				if (Math.abs(U.vy) > 2 || Math.abs(U.vp) > 2) {
					U.yaw += U.vy * dt; U.pitch = clamp(U.pitch + U.vp * dt, -40, 40);
					const f = Math.exp(-3.2 * dt); U.vy *= f; U.vp *= f; U.idle = 0;
				} else { U.vy = U.vp = 0; U.idle += dt; }
				if (U.idle > 1.4) {
					const ty = Math.round(U.yaw / 360) * 360, kk = damp(3, dt);
					U.yaw += (ty - U.yaw) * kk; U.pitch -= U.pitch * kk;
					if (Math.abs(U.yaw - ty) < 0.05 && Math.abs(U.pitch) < 0.05) U.yaw = U.pitch = 0;
				}
			}
			// вмикач: зафіксований розряд гасне сам
			if (latch > 0 && !holding) { latch -= dt; if (latch <= 0) { latch = 0; setOn(false); snd.tick(0.5); } }
			kick = Math.max(0, kick - dt * 6);
			const sh = on ? 1 : 0;

			// поза + курсор + «дихання» (періоди різні, щоб не було маятника) + драг + дрож під час розряду
			const yaw = lerp(A.yaw, B.yaw, k) + ptr.x * 4 + Math.sin(t * 2 * Math.PI / 6.2) * 2.2 + U.yaw + sh * (Math.random() - 0.5) * 1.2;
			const pitch = lerp(A.pitch, B.pitch, k) + ptr.y * 3 + Math.cos(t * 2 * Math.PI / 4.6) * 0.9 + U.pitch + sh * (Math.random() - 0.5) * 0.8 - kick * 3;
			const roll = lerp(A.roll, B.roll, k) + Math.sin(t * 2 * Math.PI / 5.3) * 0.8;
			pivot.rotation.set(pitch * RAD, yaw * RAD, roll * RAD);
			// позиція: дуга — на переході модель відходить углиб і трохи піднімається, а не ріже екран по прямій
			const x = lerp(poseX(i0), poseX(i1), k) * visW + ptr.x * 0.03;
			const yBase = DESK ? -0.02 * visH : 0.19 * visH;
			const y = yBase + arcK * 0.06 * visH * (DESK ? 1 : 0.4) + Math.sin(t * 2 * Math.PI / 3.7) * 0.012 * visH - ptr.y * 0.02 - (1 - e) * 0.08 * visH;
			const z = -arcK * (DESK ? 1.6 : 0.8) - kick * 0.12;
			const sc = baseScale * lerp(A.s, B.s, k);
			const jit = sh * 0.004 * visH;
			pivot.position.set(x + (Math.random() - 0.5) * jit, y + (Math.random() - 0.5) * jit, z);
			pivot.scale.setScalar(sc * (0.86 + 0.14 * e));
			pivot.updateMatrixWorld(true);
			floor.position.set(x, y - 1.15 * sc, z - 0.4);
			floor.scale.set(3.4 * sc, 0.8 * sc, 1);
			floor.material.opacity = (0.16 + (burst > 0 ? 0.14 : 0) + sh * 0.12) * e * (1 - 0.6 * arcK);

			// кнопка: пружина з перехльостом (натиснута — втоплена, зафіксована — напівутоплена), світіння
			if (BT.mesh) {
				const target = holding ? 0 : on ? 0.3 : 1;
				BT.bv += ((target - BT.bp) * 900 - BT.bv * 26) * dt; BT.bp += BT.bv * dt;
				BT.mesh.position.copy(BT.n).multiplyScalar(BT.depth * BT.bp);
				btnW.copy(BT.c).addScaledVector(BT.n, BT.depth * BT.bp); BT.owner.localToWorld(btnW);
				btnNW.copy(BT.n).transformDirection(BT.owner.matrixWorld);
				facing = btnNW.dot(toCam.subVectors(cam.position, btnW).normalize()) > 0.18;
				btnRW = BT.r * BT.owner.matrixWorld.getMaxScaleOnAxis();
				// наведення мишею: раз на кадр (модель рухається й під нерухомим курсором)
				hover = FINE && hoverOk && !drag.on ? hitTest(hx, hy) : null;
				const emT = on ? 2.4 + Math.random() * 1.6 : hover === 'btn' ? 0.9 : 0.12;
				BT.em += (emT - BT.em) * damp(on ? 30 : 10, dt);
				BT.mesh.material.emissiveIntensity = BT.em;
				redGlow.visible = BT.em > 0.3 && facing;
				if (redGlow.visible) { redGlow.position.copy(btnW).addScaledVector(btnNW, btnRW * 0.6); redGlow.scale.setScalar(btnRW * (on ? 4.2 : 2.8)); redGlow.material.opacity = clamp(BT.em / 3) * 0.6; }
				// підказка: пульс навколо кнопки, поки її не натискали; ховається на переходах
				const showRing = !everPressed && facing && !moving && e > 0.95;
				ring.material.opacity += ((showRing ? 1 : 0) - ring.material.opacity) * damp(5, dt);
				ring.visible = ring.material.opacity > 0.01;
				if (ring.visible) {
					const ph = (t % 1.6) / 1.6;
					ring.position.copy(btnW).addScaledVector(btnNW, btnRW * 0.3);
					ring.scale.setScalar(btnRW * (2.1 + ph * 1.9));
					ring.material.color.setScalar(1 - ph * 0.85);
				}
			} else hover = FINE && hoverOk && !drag.on ? hitTest(hx, hy) : null;
			sticky.style.cursor = drag.on && drag.moved ? 'grabbing' : hover === 'btn' ? 'pointer' : hover === 'body' ? 'grab' : '';

			// розряд: на приході на новий крок — одразу, далі сплесками раз на 2–3 с; на переході приглушений;
			// поки вмикач натиснуто — безперервно
			if (on) { burst = Math.max(burst, 0.06); burstPow = 1.5; }
			const level = lerp(A.arc, B.arc, k) * (moving ? 0.6 : 1);
			if (cardIdx !== lastCard) { if (lastCard >= 0) { burst = 0.42; burstPow = level * 1.2; } lastCard = cardIdx; }
			nextBurst -= dt;
			if (nextBurst <= 0 && !burst) { burst = 0.28 + 0.12 * level; burstPow = level; nextBurst = 2 + Math.random(); }
			if (burst > 0 && e > 0.6) {
				burst = Math.max(0, burst - dt);
				core.visible = glow.visible = branch.visible = Math.random() > 0.12;
				const mid = arc(burstPow);
				if (Math.random() < 0.45) emit(mid, DESK ? 3 : 1, 1.1 * burstPow);
				if (!burst) hideArc();
			} else hideArc();

			const pa = sGeo.attributes;
			for (let i = 0; i < MAX; i++) {
				const q = parts[i];
				if (q.life <= 0) { pa.alpha.array[i] = 0; continue; }
				q.v.y -= 2.6 * dt; q.v.multiplyScalar(Math.exp(-1.8 * dt)); q.p.addScaledVector(q.v, dt); q.life -= dt * 1.6;
				pa.position.array[i * 3] = q.p.x; pa.position.array[i * 3 + 1] = q.p.y; pa.position.array[i * 3 + 2] = q.p.z;
				pa.alpha.array[i] = Math.max(q.life, 0);
			}
			pa.position.needsUpdate = pa.alpha.needsUpdate = true;

			r.render(scene, cam);
		};
		// прогрів: шейдери дуги, іскор і світла компілюються зараз, а не на першому розряді (інакше — провал кадру ~50 мс)
		pivot.scale.setScalar(baseScale); core.visible = glow.visible = branch.visible = true; emit(new THREE.Vector3(), 1, 0);
		FORMS.forEach(() => { arc(1); r.render(scene, cam); }); r.compile(scene, cam); hideArc();
		host.classList.add('is-ready');
		// пошук кнопки — один раз, коли модель уже на екрані (розбір текстури й трикутників ~десятки мс, не під час кроків)
		setTimeout(() => {
			try { findButton(); } catch (er) { console.warn('skh: кнопку не знайдено', er); }
			if (BT.mesh) { BT.mesh.material.emissiveIntensity = 0.5; r.compile(scene, cam); }
		}, 300);
		// гачок для перевірки: кадр сцени як PNG і екранні координати кнопки
		window.skhDebug = {
			pivot, POSES, U, png: () => { r.render(scene, cam); return r.domElement.toDataURL('image/png'); },
			btn: () => {
				if (!BT.mesh) return null;
				const v = btnW.clone().project(cam), bx = canvas.getBoundingClientRect();
				return { tris: BT.mesh.geometry.attributes.position.count / 3, facing, r: btnRW, x: bx.left + (v.x + 1) / 2 * bx.width, y: bx.top + (1 - v.y) / 2 * bx.height, on, latch };
			}
		};
	})().catch(e => { console.error(e); host.classList.add('is-fail'); });

	// ── кадр сторінки
	let cur = 0, sp = progress(), last = performance.now(), visible = true, tw = 0;
	const setCard = k => {
		if (k === cur) return;
		cards[cur].classList.remove('is-cur'); dots[cur] && dots[cur].classList.remove('is-cur');
		cards[k].classList.add('is-cur'); dots[k] && dots[k].classList.add('is-cur');
		cur = k;
	};
	const frame = now => {
		const dt = Math.min(0.05, (now - last) / 1000); last = now;
		const p = progress();
		// згладження прогресу не залежить від частоти екрана (60/120/144 Гц)
		sp += (p - sp) * damp(DESK ? 10 : 6, dt);
		if (Math.abs(p - sp) < 0.0002) sp = p;
		const s = sp * (N - 1), i0 = Math.min(N - 2, Math.floor(s)), u = s - i0;
		setCard(Math.round(s));
		if (hint) hint.classList.toggle('is-off', p > 0.02);
		// ПК: скрол уже йде з easing (крок по часу); телефон — скрол лінійний, тож поза пом'якшується тут
		if (S) S(i0, DESK ? u : ease(u), cur, (u > 0.02 && u < 0.98) || !!tw, dt);
		if (visible && !document.hidden) requestAnimationFrame(frame);
	};
	const run = () => { last = performance.now(); requestAnimationFrame(frame); };
	new IntersectionObserver(es => { const was = visible; visible = es[0].isIntersecting; if (visible && !was) run(); if (!visible) interact.off(); }, { rootMargin: '120px' }).observe(host);
	document.addEventListener('visibilitychange', () => { if (document.hidden) interact.off(); else if (visible) run(); });
	run();

	if (!DESK) return;

	// ── ПК: покрокова прокрутка закріпленої зони
	const STEP = 1.6;
	const at = i => start + (end - start) * (i / (N - 1));
	const nearest = () => Math.round(progress() * (N - 1));
	let idx = 0, busyUntil = 0, stepT = 0, lastT = 0, lastMag = 0, acc = 0, mode = 'eat', below = false;
	// з місця — плавний розгін і гальмування (sine in-out); якщо попередній перехід ще йде — без повторного розгону (ease-out)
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
		// інерцію жесту, що запустив крок, ковтаємо більшу частину переходу — далі новий жест одразу веде на наступну картку
		idx = i; acc = 0; stepT = now; busyUntil = now + STEP * 700;
		tween(at(i), STEP);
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
			if (Math.abs(scrollY - at(k)) > 4) { idx = k; tween(at(k), 0.6); }
		}, 180);
	}, { passive: true });
})();
