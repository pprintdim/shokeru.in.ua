// 3D-огляд шокерів на головній (модуль extension/module/shokers3d): дві GLB-моделі (OSA 928 Power, HY-X10 Police)
// в одній сцені three.js. Тягнути — обертати, клік/тап або кнопка — розряд між електродами (дуга, іскри, спалах,
// тріск через WebAudio), кнопка — ліхтар (промінь + світло). three.js і моделі вантажаться лише коли секція
// підʼїжджає до екрана; рендер стоїть на паузі, поки її не видно. Під велкомом файли тягнуться в кеш заздалегідь.
const sec = document.getElementById('s3d');

if (sec) {
	const stage = document.getElementById('s3dStage');
	const flash = sec.querySelector('.s3d__flash');
	const D = sec.dataset;
	const MODELS = JSON.parse(D.models || '[]');
	const RM = matchMedia('(prefers-reduced-motion: reduce)').matches;

	// геометрія кожної моделі в її власних координатах (довга вісь — X): куди дивиться перед, де електроди й лінза ліхтаря
	const GEO = {
		// координати електродів звірені фронтальними кадрами з маркерами (s3dDebug.frame({marks:true}))
		osa:   { front: -1, fit: 2.05, tilt: .38, electrodes: [[-.95, -.005, .125], [-.95, -.005, -.135]], lens: [-.95, -.075, 0], lensR: .062, beamR: .42, beamLen: 1.7, arcAmp: .2 },
		hyx10: { front: -1, fit: 2.55, tilt: .5, electrodes: [[-.95, -.06, -.06], [-.95, -.06, .06]], lens: [-.95, 0, 0], lensR: .06, beamR: .4, beamLen: 1.9, arcAmp: .22 },
		// Phazzer: перед — гніздо картриджа, дуга між його бічними контактами; ліхтар — зверху над гніздом
		phazzer: { front: -1, fit: 2.15, tilt: .25, electrodes: [[-.95, 0, -.04], [-.95, 0, .18]], lens: [-.94, .19, .07], lensR: .035, beamR: .3, beamLen: 1.5, arcAmp: .2 },
		// OSA 800 mini: електроди — верхній і правий шипи біля лінзи
		osa800: { front: 1, fit: 1.9, tilt: .35, electrodes: [[.95, .142, .025], [.95, .01, -.188]], lens: [.95, 0, 0], lensR: .1, beamR: .45, beamLen: 1.7, arcAmp: .22 }
	};

	/* ---------- прогрів кешу: під велкомом (після hero-роликів) або коли секція близько ---------- */
	let warmed = false;
	function warm() {
		if (warmed) return;
		warmed = true;
		let list = [];
		try { list = JSON.parse(D.warm || '[]'); } catch (e) { /* ignore */ }
		list.forEach(u => fetch(u, { credentials: 'same-origin', priority: 'low' }).then(r => r.arrayBuffer()).catch(() => {}));
	}
	// черга під велкомом: поки window.wlHold — нічого не тягнемо; на 'wl:idle' (велком грає й докачаний) — прогрів кешу
	if (window.wlHold) document.addEventListener('wl:idle', warm, { once: true });

	let started = false;
	function observe() {
		new IntersectionObserver((entries, io) => entries.forEach(e => {
			if (!e.isIntersecting || started) return;
			started = true; io.disconnect(); warm(); init();
		}), { rootMargin: '600px 0px' }).observe(sec);
	}
	// секція стоїть одразу під hero, тож без черги three.js і моделі пішли б ще під прелоадером
	if (window.wlHold) document.addEventListener('wl:idle', observe, { once: true }); else observe();

	/* ---------- звук розряду: білий шум із тріском + короткий «зап» ---------- */
	const soundBtn = sec.querySelector('[data-s3d-sound]');
	let soundOn = true;
	try { soundOn = sessionStorage.getItem('s3dSound') !== '0'; } catch (e) { /* ignore */ }
	let ac = null;
	function applySound() {
		soundBtn.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
		const label = soundOn ? D.soundOff : D.soundOn;
		soundBtn.setAttribute('aria-label', label); soundBtn.title = label;
	}
	soundBtn.addEventListener('click', () => { soundOn = !soundOn; try { sessionStorage.setItem('s3dSound', soundOn ? '1' : '0'); } catch (e) { /* ignore */ } applySound(); if (soundOn) crackle(.5); });
	applySound();
	function crackle(power) {
		if (!soundOn) return;
		try {
			ac = ac || new (window.AudioContext || window.webkitAudioContext)();
			if (ac.state === 'suspended') ac.resume();
			const dur = .42 + power * .12, sr = ac.sampleRate, buf = ac.createBuffer(1, Math.floor(sr * dur), sr), d = buf.getChannelData(0);
			let env = 0;
			for (let i = 0; i < d.length; i++) {
				if (Math.random() < .0035) env = .6 + Math.random() * .4;
				env *= .9972;
				d[i] = (Math.random() * 2 - 1) * env;
			}
			const src = ac.createBufferSource(); src.buffer = buf;
			const hp = ac.createBiquadFilter(); hp.type = 'highpass'; hp.frequency.value = 1500;
			const g = ac.createGain(); g.gain.setValueAtTime(.5 * Math.min(power, 1.6), ac.currentTime); g.gain.exponentialRampToValueAtTime(.01, ac.currentTime + dur);
			src.connect(hp).connect(g).connect(ac.destination); src.start();
			// низький гул дуги
			const o = ac.createOscillator(), og = ac.createGain(); o.type = 'sawtooth';
			o.frequency.setValueAtTime(110, ac.currentTime); o.frequency.exponentialRampToValueAtTime(55, ac.currentTime + dur);
			og.gain.setValueAtTime(.08, ac.currentTime); og.gain.exponentialRampToValueAtTime(.001, ac.currentTime + dur);
			o.connect(og).connect(ac.destination); o.start(); o.stop(ac.currentTime + dur);
		} catch (e) { /* без звуку */ }
	}

	/* ---------- сцена ---------- */
	async function init() {
		const base = D.three;
		const THREE = await import(base + 'three.module.min.js');
		const { GLTFLoader } = await import(base + 'addons/loaders/GLTFLoader.js');
		const { RoomEnvironment } = await import(base + 'addons/environments/RoomEnvironment.js');
		const { MeshoptDecoder } = await import(base + 'addons/libs/meshopt_decoder.module.js');

		const r = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
		r.setPixelRatio(Math.min(devicePixelRatio, innerWidth < 768 ? 1.5 : 2));
		r.outputColorSpace = THREE.SRGBColorSpace;
		r.toneMapping = THREE.ACESFilmicToneMapping;
		r.toneMappingExposure = 1.05;
		stage.appendChild(r.domElement);

		const scene = new THREE.Scene();
		scene.environment = new THREE.PMREMGenerator(r).fromScene(new RoomEnvironment(), .04).texture;
		const cam = new THREE.PerspectiveCamera(30, 1, .1, 60);
		scene.add(new THREE.AmbientLight(0xffffff, .45));
		const key = new THREE.DirectionalLight(0xffffff, 2); key.position.set(3, 4, 5); scene.add(key);
		const rim = new THREE.DirectionalLight(0xc5ff24, 1.6); rim.position.set(-4, 2, -3); scene.add(rim);
		const rim2 = new THREE.DirectionalLight(0x7fb7ff, 1); rim2.position.set(4, -2, -2); scene.add(rim2);
		const arcLight = new THREE.PointLight(0xdcff5a, 0, 3, 1.8); scene.add(arcLight);

		const pivot = new THREE.Group(); scene.add(pivot);

		function resize() {
			const w = stage.clientWidth, h = stage.clientHeight;
			if (!w || !h) return;
			r.setSize(w, h, false); cam.aspect = w / h;
			cam.position.set(0, .05, 4.6 / Math.min(1, cam.aspect)); cam.lookAt(0, 0, 0); cam.updateProjectionMatrix();
		}
		new ResizeObserver(resize).observe(stage); resize();

		/* ---------- продукти ---------- */
		const loader = new GLTFLoader(); loader.setMeshoptDecoder(MeshoptDecoder);
		const beamMat = new THREE.ShaderMaterial({
			transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, side: THREE.DoubleSide,
			uniforms: { c: { value: new THREE.Color(0xfff3cc) }, k: { value: 0 } },
			// яскравіше біля лінзи (uv.y=1 у вершині конуса), згасає до кінця; краї конуса мʼякі (френель — силует прозоріший)
			vertexShader: 'varying vec2 vUv;varying vec3 vN,vV;void main(){vUv=uv;vec4 mv=modelViewMatrix*vec4(position,1.);vN=normalize(normalMatrix*normal);vV=-mv.xyz;gl_Position=projectionMatrix*mv;}',
			fragmentShader: 'varying vec2 vUv;varying vec3 vN,vV;uniform vec3 c;uniform float k;void main(){float t=vUv.y;float f=abs(dot(normalize(vN),normalize(vV)));float a=pow(t,1.6)*.55*k*(.45+.55*f);gl_FragColor=vec4(c,a);}'
		});
		// відблиск лампи — білборд із радіальним градієнтом, видно з будь-якого кута
		const glareTex = (() => {
			const cv = document.createElement('canvas'); cv.width = cv.height = 128; const x = cv.getContext('2d');
			const g = x.createRadialGradient(64, 64, 0, 64, 64, 64); g.addColorStop(0, 'rgba(255,250,230,1)'); g.addColorStop(.25, 'rgba(255,245,210,.55)'); g.addColorStop(.6, 'rgba(255,240,190,.12)'); g.addColorStop(1, 'rgba(255,240,190,0)');
			x.fillStyle = g; x.fillRect(0, 0, 128, 128); const t = new THREE.CanvasTexture(cv); t.colorSpace = THREE.SRGBColorSpace; return t;
		})();
		const P = MODELS.map(m => {
			const g = new THREE.Group(); g.visible = false; pivot.add(g);
			return { key: m.key, src: m.src, geo: GEO[m.key] || GEO.osa, g, ready: false, light: false };
		});

		P.forEach(pr => {
			loader.load(pr.src, gltf => {
				const G = pr.geo, root = gltf.scene;
				root.traverse(o => {
					if (!o.isMesh) return;
					o.material.side = THREE.FrontSide; o.material.envMapIntensity = .9;
					if ('roughness' in o.material) o.material.roughness = Math.min(1, o.material.roughness + .05);
					o.frustumCulled = false;
				});
				const box = new THREE.Box3().setFromObject(root), size = box.getSize(new THREE.Vector3()), c = box.getCenter(new THREE.Vector3());
				root.position.sub(c);
				// перед кожної моделі дивиться вправо (+X): у кого він по -X — розвертаємо тримач, координати
				// електродів і лінзи лишаються в системі моделі (localToWorld)
				const holder = new THREE.Group(); holder.add(root); holder.scale.setScalar(G.fit / Math.max(size.x, 1e-3));
				holder.rotation.y = G.front < 0 ? Math.PI : 0;
				const V = a => new THREE.Vector3(a[0] - c.x, a[1] - c.y, a[2] - c.z);
				const dir = new THREE.Vector3(G.front, 0, 0), lens = V(G.lens);
				// ліхтар: світна лінза, промінь-конус (вершина в лінзі), spot-світло вздовж променя
				const lensMesh = new THREE.Mesh(new THREE.CircleGeometry(G.lensR, 32), new THREE.MeshBasicMaterial({ color: 0xfff6d8, transparent: true, opacity: 0 }));
				lensMesh.position.copy(lens).addScaledVector(dir, .012); lensMesh.rotation.y = G.front > 0 ? Math.PI / 2 : -Math.PI / 2;
				const beam = new THREE.Mesh(new THREE.ConeGeometry(G.beamR, G.beamLen, 48, 1, true), beamMat.clone());
				beam.position.copy(lens).addScaledVector(dir, G.beamLen / 2); beam.rotation.z = G.front > 0 ? Math.PI / 2 : -Math.PI / 2;
				const spot = new THREE.SpotLight(0xfff1c8, 0, 7, .5, .6, 1.2); spot.position.copy(lens); spot.target.position.copy(lens).addScaledVector(dir, 4);
				const glare = new THREE.Sprite(new THREE.SpriteMaterial({ map: glareTex, transparent: true, opacity: 0, depthWrite: false, blending: THREE.AdditiveBlending }));
				glare.position.copy(lens).addScaledVector(dir, .04); glare.scale.setScalar(G.lensR * 9);
				root.add(lensMesh, beam, spot, spot.target, glare);
				const tiltG = new THREE.Group(); tiltG.rotation.z = G.tilt; tiltG.add(holder); pr.g.add(tiltG);
				Object.assign(pr, { root, holder, tiltG, lensMesh, beam, spot, glare, electrodes: G.electrodes.map(V), lensAt: lens.clone(), lensOut: lens.clone().add(dir), ready: true });
				if (cur === P.indexOf(pr)) onReady();
			}, undefined, e => console.error(e));
		});

		/* ---------- дуга розряду ---------- */
		const coreMat = new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: .95, depthWrite: false, blending: THREE.AdditiveBlending });
		const glowMat = new THREE.MeshBasicMaterial({ color: 0xc5ff24, transparent: true, opacity: .32, depthWrite: false, blending: THREE.AdditiveBlending });
		const core = new THREE.Mesh(new THREE.BufferGeometry(), coreMat), glow = new THREE.Mesh(new THREE.BufferGeometry(), glowMat), branch = new THREE.Mesh(new THREE.BufferGeometry(), glowMat.clone());
		branch.material.opacity = .3;
		[core, glow, branch].forEach(m => { m.visible = false; m.frustumCulled = false; scene.add(m); });
		const tmpA = new THREE.Vector3(), tmpB = new THREE.Vector3(), tmpU = new THREE.Vector3(), tmpW = new THREE.Vector3(), tmpOut = new THREE.Vector3(), UP = new THREE.Vector3(0, 1, 0), RIGHT = new THREE.Vector3(1, 0, 0);
		// ламана між a і b: випадкові зсуви поперек, out — світовий напрям «від приладу», куди дуга вигинається
		function jagged(a, b, seg, amp, out, bias) {
			const pts = [], dir = b.clone().sub(a), len = dir.length(); dir.normalize();
			tmpU.crossVectors(dir, Math.abs(dir.y) < .9 ? UP : RIGHT).normalize(); tmpW.crossVectors(dir, tmpU);
			for (let i = 0; i <= seg; i++) {
				const t = i / seg, env = Math.sin(t * Math.PI), p = a.clone().lerp(b, t);
				p.addScaledVector(tmpU, (Math.random() - .5 + (bias ? bias.x : 0)) * amp * env * len).addScaledVector(tmpW, (Math.random() - .5 + (bias ? bias.y : 0)) * amp * env * len);
				if (out) p.addScaledVector(out, (.25 + Math.random() * .35) * amp * env * len * 2);
				pts.push(p);
			}
			return pts;
		}
		function tube(mesh, pts, radius) {
			const g = new THREE.TubeGeometry(new THREE.CatmullRomCurve3(pts), pts.length * 2, radius, 5, false);
			mesh.geometry.dispose(); mesh.geometry = g;
		}
		function updateArc(pr, power) {
			pr.root.updateMatrixWorld(true);
			const a = pr.root.localToWorld(tmpA.copy(pr.electrodes[0])), b = pr.root.localToWorld(tmpB.copy(pr.electrodes[1]));
			const s = pr.holder.scale.x, amp = pr.geo.arcAmp * (.7 + power * .3);
			// напрям «від приладу» у світі — від лінзи вперед
			const out = pr.root.localToWorld(tmpOut.copy(pr.lensOut)).sub(pr.root.localToWorld(tmpW.copy(pr.lensAt))).normalize().clone();
			const main = jagged(a, b, 14, amp, out);
			const rs = Math.min(s, 1.1); tube(core, main, .0055 * rs); tube(glow, main, .02 * rs * (.8 + Math.random() * .4));
			const k = 4 + Math.floor(Math.random() * 6), from = main[k], to = main[Math.min(main.length - 1, k + 3 + Math.floor(Math.random() * 3))];
			tube(branch, jagged(from, to, 6, amp * 1.6, out, { x: Math.random() - .5, y: Math.random() - .5 }), .012 * rs);
			const mid = a.clone().lerp(b, .5);
			arcLight.position.copy(mid); arcLight.intensity = (1.2 + Math.random() * 2.4) * power;
			return mid;
		}
		function hideArc() { core.visible = glow.visible = branch.visible = false; arcLight.intensity = 0; }

		/* ---------- іскри ---------- */
		const MAX = 220, sGeo = new THREE.BufferGeometry(), sPos = new Float32Array(MAX * 3), sA = new Float32Array(MAX);
		sGeo.setAttribute('position', new THREE.BufferAttribute(sPos, 3)); sGeo.setAttribute('alpha', new THREE.BufferAttribute(sA, 1));
		const sMat = new THREE.ShaderMaterial({
			transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, uniforms: { col: { value: new THREE.Color(0xd9ff6a) } },
			vertexShader: 'attribute float alpha;varying float va;void main(){va=alpha;vec4 mv=modelViewMatrix*vec4(position,1.);gl_PointSize=(6.+10.*alpha)*(300./-mv.z)*.012;gl_Position=projectionMatrix*mv;}',
			fragmentShader: 'varying float va;uniform vec3 col;void main(){vec2 p=gl_PointCoord-.5;float d=length(p);if(d>.5)discard;float k=smoothstep(.5,.05,d);gl_FragColor=vec4(mix(col,vec3(1.),k*.8),va*k);}'
		});
		const sparks = new THREE.Points(sGeo, sMat); sparks.frustumCulled = false; scene.add(sparks);
		const parts = []; for (let i = 0; i < MAX; i++) parts.push({ life: 0, p: new THREE.Vector3(), v: new THREE.Vector3() });
		let cursor = 0;
		function emit(at, n, speed) {
			for (let k = 0; k < n; k++) {
				const q = parts[cursor]; cursor = (cursor + 1) % MAX;
				q.p.copy(at); q.v.set(Math.random() - .5, Math.random() - .3, Math.random() - .5).normalize().multiplyScalar(speed * (.5 + Math.random()));
				q.life = .5 + Math.random() * .5;
			}
		}

		/* ---------- стан ---------- */
		let cur = 0, enter = 0, rotY = 0, vel = 0, drag = false, lx = 0, sy = 0, moved = 0, tiltX = 0, tTilt = 0;
		let act = 0, actT = 0, power = 1, combo = 0, lastFire = 0, shake = 0, inView = false, demoTimer = 0;
		const BASE = RM ? 0 : .45;
		const tabs = [...sec.querySelectorAll('[data-s3d-tab]')], panels = [...sec.querySelectorAll('[data-s3d-panel]')];
		const fireBtn = sec.querySelector('[data-s3d-fire]'), lightBtn = sec.querySelector('[data-s3d-light]');

		function onReady() {
			sec.classList.add('is-ready');
			clearTimeout(demoTimer); demoTimer = setTimeout(() => { if (inView) fire(true); }, 1400);
		}
		function show(i) {
			cur = i; enter = 0; act = 0; hideArc(); rotY = 0; vel = 2.2;
			P.forEach((p, k) => { p.g.visible = k === i; });
			tabs.forEach((t, k) => { t.classList.toggle('is-active', k === i); t.setAttribute('aria-selected', k === i ? 'true' : 'false'); });
			panels.forEach((p, k) => p.classList.toggle('is-active', k === i));
			applyLight();
			if (P[i].ready) onReady(); else sec.classList.remove('is-ready');
		}
		function fire(auto) {
			const pr = P[cur];
			if (!pr.ready) return;
			const now = performance.now(); combo = now - lastFire < 900 ? Math.min(combo + 1, 3) : 0; lastFire = now;
			power = 1 + combo * .35; act = 1; actT = 0; shake = .5 + combo * .25;
			flash.classList.remove('is-on'); void flash.offsetWidth; flash.classList.add('is-on');
			if (!auto) crackle(power);
			if (navigator.vibrate && !auto) navigator.vibrate(30);
		}
		function applyLight() {
			const pr = P[cur];
			lightBtn.setAttribute('aria-pressed', pr.light ? 'true' : 'false');
		}
		tabs.forEach((t, k) => t.addEventListener('click', () => show(k)));
		fireBtn.addEventListener('click', () => fire(false));
		lightBtn.addEventListener('click', () => { const pr = P[cur]; pr.light = !pr.light; applyLight(); });

		/* вказівник: тягнути — обертати, клік/тап — розряд */
		stage.addEventListener('pointerdown', e => { if (e.target.closest('button')) return; drag = true; lx = e.clientX; sy = e.clientY; moved = 0; stage.classList.add('is-drag'); stage.setPointerCapture(e.pointerId); });
		stage.addEventListener('pointermove', e => {
			const b = stage.getBoundingClientRect(); tTilt = ((e.clientY - b.top) / b.height - .5) * .3;
			if (!drag) return;
			const dx = e.clientX - lx; lx = e.clientX; moved += Math.abs(dx); rotY += dx * .011; vel = dx * .5;
		});
		stage.addEventListener('pointerleave', () => { tTilt = 0; });
		stage.addEventListener('pointerup', e => {
			if (!drag) return;
			drag = false; stage.classList.remove('is-drag');
			if (moved < 6 && Math.abs(e.clientY - sy) < 6) {
				const b = stage.getBoundingClientRect();
				flash.style.setProperty('--fx', ((e.clientX - b.left) / b.width * 100).toFixed(1) + '%');
				flash.style.setProperty('--fy', ((e.clientY - b.top) / b.height * 100).toFixed(1) + '%');
				fire(false);
			}
		});
		stage.addEventListener('pointercancel', () => { drag = false; stage.classList.remove('is-drag'); });

		/* рендер лише поки секцію видно (і не за велкомом) */
		let raf = 0;
		const clock = new THREE.Clock();
		function kick() { if (!raf && inView && !document.body.classList.contains('welcome-behind')) { clock.getDelta(); raf = requestAnimationFrame(loop); } }
		document.addEventListener('welcome:closed', kick, { once: true });
		new IntersectionObserver(entries => entries.forEach(e => {
			const was = inView; inView = e.isIntersecting;
			if (inView && !was) { if (P[cur].ready) onReady(); kick(); }
		}), { threshold: .25 }).observe(sec);

		const ease = x => x < 0 ? 0 : x > 1 ? 1 : x * x * (3 - 2 * x);
		function loop() {
			if (!inView) { raf = 0; return; }
			const dt = Math.min(clock.getDelta(), .05), t = clock.elapsedTime, pr = P[cur];
			enter = Math.min(enter + dt * 1.6, 1); const en = 1 - Math.pow(1 - enter, 3);
			if (!drag) { vel *= Math.exp(-2.4 * dt); rotY += (BASE + vel) * dt; }
			tiltX += (tTilt - tiltX) * (1 - Math.exp(-4 * dt));
			shake *= Math.exp(-6 * dt);
			pivot.rotation.y = rotY;
			pivot.rotation.x = tiltX + Math.sin(t * .8) * .04 + Math.sin(t * 47) * .03 * shake;
			pivot.rotation.z = Math.sin(t * .6) * .03 + Math.sin(t * 39) * .025 * shake;
			pivot.position.y = Math.sin(t * 1.1) * .04 - (1 - en) * .5;
			pivot.scale.setScalar(.6 + .4 * en);

			if (pr.ready) {
				// ліхтар: плавне ввімкнення, легке мерехтіння
				const want = pr.light ? 1 : 0, bm = pr.beam.material.uniforms.k;
				bm.value += (want - bm.value) * (1 - Math.exp(-8 * dt));
				const fl = bm.value * (.92 + Math.sin(t * 31) * .04 + Math.sin(t * 7) * .04);
				pr.lensMesh.material.opacity = fl; pr.glare.material.opacity = fl * .95; pr.spot.intensity = fl * 40;

				// розряд: ~0.55 с дуги з новою формою щокадру, іскри з електродів
				if (act) {
					actT += dt;
					const dur = .5 + combo * .1;
					if (actT < dur) {
						core.visible = glow.visible = branch.visible = Math.random() > .12;
						const mid = updateArc(pr, power);
						if (Math.random() < .5) emit(mid, 3, 1.2 * power);
						pr.electrodes.forEach(e => { if (Math.random() < .35) emit(pr.root.localToWorld(tmpA.copy(e)), 2, 1.6 * power); });
					} else { act = 0; hideArc(); }
				}
			}

			const pa = sGeo.attributes;
			for (let i = 0; i < MAX; i++) {
				const q = parts[i];
				if (q.life <= 0) { pa.alpha.array[i] = 0; continue; }
				q.v.y -= 2.6 * dt; q.v.multiplyScalar(Math.exp(-1.8 * dt)); q.p.addScaledVector(q.v, dt); q.life -= dt * 1.6;
				pa.position.array.set([q.p.x, q.p.y, q.p.z], i * 3); pa.alpha.array[i] = Math.max(q.life, 0);
			}
			pa.position.needsUpdate = pa.alpha.needsUpdate = true;

			r.render(scene, cam);
			raf = requestAnimationFrame(loop);
		}

		// тестовий гачок для headless-перевірки (положення електродів/ліхтаря): кут, розряд, ліхтар, кадр
		window.s3dDebug = {
			P, show, fire, scene, core, glow, cam, THREE, light(v) { P[cur].light = !!v; applyLight(); }, rot(v) { rotY = v; vel = 0; tTilt = 0; tiltX = 0; },
			ready() { return P[cur].ready; },
			frame(opts) {
				opts = opts || {};
				if (opts.rot !== undefined) { rotY = opts.rot; vel = 0; }
				pivot.rotation.set(0, rotY, 0); pivot.position.y = 0; pivot.scale.setScalar(1); const pr = P[cur];
				const camZ = cam.position.z;
				if (opts.zoom) { cam.position.set(0, 0, opts.zoom); cam.lookAt(0, 0, 0); }
				if (pr.ready) {
					pr.tiltG.rotation.z = opts.flat ? 0 : pr.geo.tilt;
					pr.beam.material.uniforms.k.value = pr.light ? 1 : 0; pr.lensMesh.material.opacity = pr.light ? 1 : 0; pr.glare.material.opacity = pr.light ? .95 : 0; pr.spot.intensity = pr.light ? 40 : 0;
					if (opts.arc) { core.visible = glow.visible = branch.visible = true; updateArc(pr, 1.3); } else hideArc();
					if (opts.marks) {
						// червоні кульки на точках електродів (звірка координат)
						this.marks = this.marks || [0, 1].map(() => { const m = new THREE.Mesh(new THREE.SphereGeometry(.02, 12, 12), new THREE.MeshBasicMaterial({ color: 0xff2020 })); scene.add(m); return m; });
						pr.root.updateMatrixWorld(true);
						this.marks.forEach((m, i) => { m.visible = true; m.position.copy(pr.root.localToWorld(pr.electrodes[i].clone())); });
					} else if (this.marks) this.marks.forEach(m => { m.visible = false; });
					if (opts.noLight) arcLight.intensity = 0;
				}
				r.render(scene, cam);
				if (opts.zoom) { cam.position.set(0, .05, camZ); cam.lookAt(0, 0, 0); }
				return r.domElement.toDataURL('image/png');
			}
		};

		show(0);
	}
}
