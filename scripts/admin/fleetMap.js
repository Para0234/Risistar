/* Flottes › Carte (admin panel): every planet of the universe, its flights live or replayed, and its fights. */
(function () {
	'use strict';
	var root = document.getElementById('fmap');
	if (!root) return;
	var cfg = JSON.parse(root.dataset.config), T = cfg.text;
	var $ = function (id) { return document.getElementById(id); };
	var canvas = $('fmapCanvas'), ctx = canvas.getContext('2d'), line = $('fmapLine'), tip = $('fmapTip'), side = $('fmapSide');

	// Flight flags (FleetMap.class.php) and mission families, which are also the legend.
	var RECALLED = 1, DESTROYED = 2, ONE_WAY = 4;
	var KINDS = {
		attack: ['#ff6b6b', [1, 2, 9, 10]], expedition: ['#5aa9ff', [11, 15]], move: ['#58d6a0', [3, 4, 5, 7]],
		recycle: ['#f2c14e', [8]], spy: ['#c792ea', [6]]
	};
	var kindOf = {};
	Object.keys(KINDS).forEach(function (k) { KINDS[k][1].forEach(function (m) { kindOf[m] = k; }); });

	var gates = [], planets = [], byPlace = {}, byId = {}, players = {}, systems = {};
	var flights = new Map(), fights = [];
	var hidden = {}, filter = null, selected = null, hover = null;
	var range = 0, from = 0, to = 0, at = 0, playing = false, speed = 600, generation = 0;
	var view = { k: 1, x: 0, y: 0 }, size = { w: 0, h: 0 }, galaxy = 1, wide = { x: 1, y: 1 }, shown = [], away = 0, hot = [];
	var clockOffset = cfg.now - Date.now() / 1000;
	var now = function () { return Date.now() / 1000 + clockOffset; };

	/* ---------- helpers ---------- */
	function el(tag, props) {
		var node = document.createElement(tag);
		Object.keys(props || {}).forEach(function (k) {
			if (k === 'kind') node.style.setProperty('--kind', props[k]);
			else if (k === 'on') node.addEventListener('click', props[k]);
			else if (k in node) node[k] = props[k];
			else node.setAttribute(k, props[k]);
		});
		[].slice.call(arguments, 2).flat().forEach(function (c) { if (c !== null && c !== undefined) node.append(c); });
		return node;
	}
	var nf = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });
	var df = new Intl.DateTimeFormat('fr-FR', { timeZone: cfg.timezone, weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
	var tf = new Intl.DateTimeFormat('fr-FR', { timeZone: cfg.timezone, day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' });
	var date = function (s) { return df.format(s * 1000); }, time = function (s) { return tf.format(s * 1000); };
	var coords = function (c) { return c[0] + ':' + c[1] + ':' + c[2]; };
	var nameOf = function (id) { var p = players[id]; return p ? p[0] + (p[1] ? ' [' + p[1] + ']' : '') : (id ? '#' + id : T.nobody); };
	function get(params) {
		return fetch('admin.php?page=fleets&' + new URLSearchParams(params), { credentials: 'same-origin' }).then(function (r) {
			if (!r.ok) throw new Error(r.status);
			return r.json();
		});
	}

	/* ---------- geometry: one galaxy at a time, stretched to the shape of the screen. The middle system is its core;
	   the systems before and after it wind out along two arms, so that neighbours stay neighbours. ---------- */
	var GOLDEN = Math.PI * (3 - Math.sqrt(5)), HALF = 500, TURNS = 2.1, CLOSE = 14, MIDDLE = Math.floor((cfg.maxSystem + 1) / 2);
	/** Radius of a position's orbit: two neighbouring systems never overlap. CLOSE is the zoom that shows the orbits. */
	var orbit = function (position) { return 1.5 + position * 4.8 / cfg.maxPlanets; };
	function systemAt(s) {
		var u = (s - MIDDLE) / (cfg.maxSystem - MIDDLE), far = Math.abs(u), r = u ? 24 + 458 * Math.sqrt(far) : 0, a = far * TURNS * 2 * Math.PI + (u < 0 ? Math.PI : 0);
		return { x: (HALF + r * Math.cos(a)) * wide.x, y: (HALF + r * Math.sin(a)) * wide.y };
	}
	/** Another galaxy is a gate in a corner, out of the ellipse: the lower ones on the left, the higher ones on the right. */
	function gate(g) { return g < galaxy ? { x: 8 * wide.x, y: (40 + 60 * g) * wide.y } : { x: 992 * wide.x, y: (g === cfg.maxGalaxy && g - galaxy > 1 ? 970 : 40 + 60 * (g - galaxy - 1)) * wide.y }; }
	function place(c) {
		if (c[0] !== galaxy) return gate(c[0]);
		var s = systemAt(c[1]), r = orbit(c[2]), a = c[2] * GOLDEN, moon = c[3] === 3 ? 0.28 : 0;
		return { x: s.x + r * Math.cos(a) + moon, y: s.y + r * Math.sin(a) - moon };
	}
	var toScreen = function (p) { return { x: p.x * view.k + view.x, y: p.y * view.k + view.y }; };
	function fit() {
		view.k = Math.min(size.w / (1000 * wide.x), size.h / (1000 * wide.y));
		view.x = (size.w - 1000 * wide.x * view.k) / 2;
		view.y = (size.h - 1000 * wide.y * view.k) / 2;
	}
	function zoom(factor, x, y) {
		var k = Math.max(0.2, Math.min(80, view.k * factor));
		view.x = x - (x - view.x) * k / view.k;
		view.y = y - (y - view.y) * k / view.k;
		view.k = k;
		draw();
	}
	function centre(c, k) {
		show(c[0]);
		var p = place(c);
		view.k = Math.max(view.k, k);
		view.x = size.w / 2 - p.x * view.k;
		view.y = size.h / 2 - p.y * view.k;
		draw();
	}
	function layout() {
		var shape = size.w / size.h;
		wide = { x: Math.max(1, Math.min(2.4, shape)), y: Math.max(1, Math.min(1.5, 1 / shape)) };
		planets.forEach(function (p) { p.at = place(p.c); });
		flights.forEach(route);
	}
	function show(g) {
		if (g === galaxy) return;
		galaxy = g; hover = null; listKey = '';
		[].forEach.call($('fmapGalaxy').querySelectorAll('button'), function (b, i) { b.classList.toggle('is-active', i + 1 === g); });
		layout(); fit();
	}
	var here = function (f) { return f.from[0] === galaxy || f.to[0] === galaxy; };

	/* ---------- data ---------- */
	function route(f) {
		f.a = place(f.from); f.b = place(f.to);
		var dx = f.b.x - f.a.x, dy = f.b.y - f.a.y;
		f.m = { x: (f.a.x + f.b.x) / 2 - dy * 0.14, y: (f.a.y + f.b.y) / 2 + dx * 0.14 };
	}
	function addFlights(data) {
		data.flights.forEach(function (r) {
			var known = flights.get(r[0]);
			if (known) return;
			var f = { id: r[0], owner: r[1], mission: r[2], from: r[3], to: r[4], target: r[5], start: r[6], arrive: r[7], leave: r[8], home: r[9], flags: r[10], ships: r[11], group: r[12], kind: kindOf[r[2]] || 'move', fights: [] };
			// A row can have lost its launch time: the way out lasted as long as the way back.
			if (f.start >= f.arrive) f.start = f.arrive - Math.max(1, f.home - f.leave);
			route(f);
			flights.set(f.id, f);
		});
		var seen = {};
		fights.forEach(function (x) { seen[x.rid] = true; });
		data.fights.forEach(function (r) {
			var f = flights.get(r[2]);
			if (!f || seen[r[0]]) return;
			var fight = { rid: r[0], at: r[1], flight: f };
			f.fights.push(fight);
			fights.push(fight);
		});
		fights.sort(function (a, b) { return a.at - b.at; });
	}
	/** Where the fleet is at `t`: its share of the way, whether it flies back or waits; null out of the air. */
	function state(f, t) {
		if (t < f.start || t > f.home) return null;
		if (f.flags & RECALLED && f.leave < f.arrive) {
			var turn = (f.leave - f.start) / (f.arrive - f.start);
			if (t < f.leave) return { p: (t - f.start) / (f.arrive - f.start) };
			return { p: turn * (1 - (t - f.leave) / Math.max(1, f.home - f.leave)), back: true };
		}
		if (t < f.arrive) return { p: (t - f.start) / (f.arrive - f.start) };
		if (f.flags & ONE_WAY) return null;
		if (f.flags & DESTROYED && t >= (f.mission !== 15 && f.fights.length ? f.fights[f.fights.length - 1].at : f.leave)) return null;
		if (t < f.leave) return { p: 1, stay: true };
		return { p: 1 - (t - f.leave) / Math.max(1, f.home - f.leave), back: true };
	}
	function along(f, p) {
		var q = 1 - p;
		return { x: q * q * f.a.x + 2 * q * p * f.m.x + p * p * f.b.x, y: q * q * f.a.y + 2 * q * p * f.m.y + p * p * f.b.y };
	}
	var concerns = function (id) { return filter.has(id); };
	var kept = function (f) { return !hidden[f.kind] && (!filter || concerns(f.owner) || concerns(f.target)); };

	function say(text) { $('fmapState').textContent = text || ''; }
	function loadLive() {
		var mine = generation;
		return get({ mode: 'live' }).then(function (data) {
			if (mine !== generation) return;
			var keep = selected && selected.id;
			flights.clear(); fights = [];
			addFlights(data);
			selected = keep && flights.get(keep) || null;
			hover = null;
			say('');
			refresh();
		}).catch(function () { if (mine === generation) say(T.error); });
	}
	function loadRange(days) {
		var mine = generation, slices = [], done = 0, day = 86400;
		to = Math.floor(now()); from = to - days * day; at = from;
		for (var start = from; start < to; start += day) slices.push(start);
		flights.clear(); fights = [];
		say(T.loading);
		function next() {
			if (!slices.length || mine !== generation) return;
			var start = slices.shift();
			return get({ mode: 'replay', from: start, to: start + day }).then(function (data) {
				if (mine !== generation) return;
				addFlights(data);
				done++;
				say(done < days ? T.loading + ' ' + done + '/' + days : '');
				histogram(); refresh();
				return next();
			});
		}
		Promise.all([next(), next()]).catch(function () { if (mine === generation) say(T.error); });
	}

	/* ---------- map ---------- */
	/** How long a fight stays lit, before and after its second. */
	function reach() { return range ? Math.max(900, speed * 1.5) : 3600; }
	function dot(p, r, colour) { ctx.fillStyle = colour; ctx.beginPath(); ctx.arc(p.x, p.y, r, 0, 7); ctx.fill(); }
	function ring(p, r, colour, width) { ctx.strokeStyle = colour; ctx.lineWidth = width; ctx.beginPath(); ctx.arc(p.x, p.y, r, 0, 7); ctx.stroke(); }
	function text(value, x, y, colour, font) { ctx.font = font || '11px sans-serif'; ctx.fillStyle = colour; ctx.textAlign = 'center'; ctx.fillText(value, x, y); }
	var inside = function (p, m) { return p.x > -m && p.y > -m && p.x < size.w + m && p.y < size.h + m; };
	function curve(f, colour, width, alpha) {
		var a = toScreen(f.a), m = toScreen(f.m), b = toScreen(f.b);
		ctx.globalAlpha = alpha; ctx.strokeStyle = colour; ctx.lineWidth = width;
		ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.quadraticCurveTo(m.x, m.y, b.x, b.y); ctx.stroke();
		ctx.globalAlpha = 1;
	}
	/** Close up: the star, an orbit for each planet, and the system's coordinates. */
	function drawSystem(p, s, k) {
		var glow = ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, 1.3 * k);
		glow.addColorStop(0, '#fff6dc'); glow.addColorStop(0.22, '#ffd98a'); glow.addColorStop(0.4, '#ffb34744'); glow.addColorStop(1, '#ffb34700');
		dot(p, 1.3 * k, glow);
		for (var i = 1; i <= cfg.maxPlanets; i++) if (byPlace[galaxy + ':' + s + ':' + i]) ring(p, orbit(i) * k, '#4c678a77', 1);
		text(galaxy + ':' + s, p.x, p.y + 1.3 * k + 4, '#cfe2fa', 'bold 13px sans-serif');
	}
	function drawGalaxy(k) {
		var c = toScreen({ x: HALF * wide.x, y: HALF * wide.y });
		ctx.save(); ctx.translate(c.x, c.y); ctx.scale(wide.x, wide.y);
		var glow = ctx.createRadialGradient(0, 0, 0, 0, 0, 500 * k);
		glow.addColorStop(0, '#5b7fb477'); glow.addColorStop(0.12, '#31568a55'); glow.addColorStop(0.6, '#14253d44'); glow.addColorStop(1, '#05080e00');
		dot({ x: 0, y: 0 }, 500 * k, glow);
		ctx.restore();
		var arms = [[], []];
		for (var s = 1; s <= cfg.maxSystem; s++) if (s !== MIDDLE) arms[s < MIDDLE ? 0 : 1].push(toScreen(systemAt(s)));
		ctx.strokeStyle = '#6f9bd022'; ctx.lineWidth = Math.max(8, Math.min(15 * k, 26 * Math.max(1, k * 0.5))); ctx.lineCap = ctx.lineJoin = 'round';
		arms.forEach(function (arm) { ctx.beginPath(); arm.forEach(function (p) { ctx.lineTo(p.x, p.y); }); ctx.stroke(); });
		for (s = 1; s <= cfg.maxSystem; s++) {
			var p = toScreen(systemAt(s));
			if (!inside(p, 30 + 7 * k)) continue;
			if (k > CLOSE && systems[galaxy + ':' + s]) { drawSystem(p, s, k); continue; }
			dot(p, Math.max(0.8, Math.min(2, k)), '#3d5573');
			if (k > 2.2 && (systems[galaxy + ':' + s] || k > 4) || s % 25 === 0 || s === 1) text(String(s), p.x, p.y + (k > 2.2 ? Math.min(7.5 * k, 60) : 16), s % 25 && s !== 1 ? '#7f9bbb' : '#8fb0d8', s % 25 && s !== 1 ? '10px sans-serif' : 'bold 11px sans-serif');
		}
		gates = [];
		for (var g = 1; g <= cfg.maxGalaxy; g++) {
			if (g === galaxy) continue;
			var q = toScreen(gate(g)), left = g < galaxy;
			q.x = Math.max(8, Math.min(size.w - 8, q.x));
			ctx.font = 'bold 12px sans-serif'; ctx.textAlign = left ? 'left' : 'right'; ctx.fillStyle = '#a9c8ee';
			ctx.fillText(left ? '‹ ' + T.galaxy + ' ' + g : T.galaxy + ' ' + g + ' ›', q.x, q.y - 12);
			gates.push({ g: g, on: { x: q.x + (left ? 40 : -40), y: q.y - 16 } });
		}
	}
	function drawPlanet(p, k) {
		var q = toScreen(p.at);
		p.on = null;
		if (p.c[0] !== galaxy || !inside(q, 20)) return;
		var off = filter && !concerns(p.owner), status = (players[p.owner] || [])[2];
		var r = Math.max(2.2, Math.min(6 + k * 0.12, k * 1.8)) * (p.c[3] === 3 ? 0.6 : 1);
		ctx.globalAlpha = off ? 0.2 : 1;
		dot(q, r, status === 'i' ? '#66707c' : status === 'v' ? '#5fb7c9' : '#a9cdf5');
		if (filter && !off) ring(q, r + 3, '#fff', 1.5);
		if (k > 6 && p.c[3] === 1 && !off) {
			text((players[p.owner] || [''])[0], q.x, q.y + r + 12, '#c4d6ea');
			if (k > CLOSE) text(p.c[2] + ' · ' + p.name, q.x, q.y + r + 25, '#8da3bb');
		}
		ctx.globalAlpha = 1;
		p.on = q;
	}
	function shape(q, r, sides, turn) {
		ctx.beginPath();
		for (var i = 0; i < sides; i++) ctx.lineTo(q.x + r * Math.cos(turn + i * 2 * Math.PI / sides), q.y + r * Math.sin(turn + i * 2 * Math.PI / sides));
		ctx.closePath(); ctx.fill(); ctx.stroke();
	}
	/** A lair (diamond), the Bastion (hexagon) or the mobile moon (crescent), which is seen on its way; hollow while it is gone. */
	function drawLandmark(p, k) {
		var trip = p.trip, gone = !!trip && !range && at < trip[0], start = gone && byId[trip[2]], where = p.at;
		p.on = null;
		if (start && (p.c[0] === galaxy || start.c[0] === galaxy)) {
			var a = place(start.c), b = place(p.c), share = Math.max(0, Math.min(1, (at - trip[1]) / (trip[0] - trip[1])));
			var sa = toScreen(a), sb = toScreen(b);
			where = { x: a.x + (b.x - a.x) * share, y: a.y + (b.y - a.y) * share };
			ctx.setLineDash([6, 6]); ctx.strokeStyle = '#ff9f43'; ctx.lineWidth = 2;
			ctx.beginPath(); ctx.moveTo(sa.x, sa.y); ctx.lineTo(sb.x, sb.y); ctx.stroke(); ctx.setLineDash([]);
			ring(sb, 9, '#ff9f43', 1.5);
		} else if (p.c[0] !== galaxy) return;
		var q = toScreen(where), r = p.role ? Math.max(8, Math.min(14, k * 2.4)) : Math.max(5.5, Math.min(12, k * 2));
		if (!inside(q, 20)) return;
		ctx.globalAlpha = filter && !concerns(p.owner) ? 0.25 : gone && !start ? 0.5 : 1;
		ctx.fillStyle = '#ff9f43'; ctx.strokeStyle = '#1a0d02'; ctx.lineWidth = 1.5;
		if (p.role === 1) {
			ring(q, r + 3, '#ff9f43', 1.5);
			dot(q, r, '#ffe2bd');
			ctx.save(); ctx.beginPath(); ctx.arc(q.x, q.y, r, 0, 7); ctx.clip(); dot({ x: q.x + r * 0.55, y: q.y - r * 0.2 }, r * 0.95, '#b8560a'); ctx.restore();
		} else shape(q, r, p.role ? 6 : 4, p.role ? Math.PI / 6 : 0);
		if (p.role || k > 3.2) {
			ctx.lineWidth = 3; ctx.strokeStyle = '#05080e'; ctx.font = 'bold 12px sans-serif'; ctx.textAlign = 'center';
			ctx.strokeText(p.name, q.x, q.y - r - 7); text(p.name, q.x, q.y - r - 7, '#ffc98f', 'bold 12px sans-serif');
		}
		ctx.globalAlpha = 1;
		p.on = q;
	}
	var landmark = function (p) { return p.lair || p.role; };
	function drawFlight(x, paths) {
		var f = x.f, colour = KINDS[f.kind][0], strong = f === selected || f === hover, q = x.on = toScreen(along(f, x.where.p));
		if (strong || paths) curve(f, colour, strong ? 2.5 : f.mission === 2 ? 2 : 1, strong ? 1 : 0.28);
		if (!inside(q, 12)) return;
		if (x.where.stay) { ring(q, strong ? 7 : 4, colour, strong ? 3 : 1.5); return; }
		var near = toScreen(along(f, x.where.p + (x.where.back ? -0.01 : 0.01)));
		var r = strong ? 10 : Math.min(8.5, 5 + Math.log10(1 + f.ships) * 0.5);
		ctx.save(); ctx.translate(q.x, q.y); ctx.rotate(Math.atan2(near.y - q.y, near.x - q.x));
		ctx.beginPath(); ctx.moveTo(r, 0); ctx.lineTo(-r * 0.8, r * 0.65); ctx.lineTo(-r * 0.4, 0); ctx.lineTo(-r * 0.8, -r * 0.65); ctx.closePath();
		// Hollow on the way back.
		if (x.where.back) { ctx.lineWidth = 1.5; ctx.strokeStyle = colour; ctx.stroke(); } else { ctx.fillStyle = colour; ctx.fill(); }
		ctx.restore();
	}
	/** A planet under attack: it grows as the impact nears, and opens the report. */
	function drawFight(h) {
		var q = h.on = toScreen(h.fight.flight.b), r = Math.max(4, Math.min(11, view.k * 1.8)) + 8 * h.power, c = r * 0.4;
		h.r = r + 5;
		ctx.globalAlpha = 0.3 + 0.7 * h.power;
		dot(q, r, '#ff4d4d');
		ring(q, r + 3, '#ffd0b0', 1.5);
		ctx.strokeStyle = '#fff'; ctx.lineWidth = 2; ctx.beginPath();
		ctx.moveTo(q.x - c, q.y - c); ctx.lineTo(q.x + c, q.y + c); ctx.moveTo(q.x + c, q.y - c); ctx.lineTo(q.x - c, q.y + c); ctx.stroke();
		ctx.globalAlpha = 1;
	}
	function draw() {
		if (!size.w) return;
		var ratio = window.devicePixelRatio || 1, width = reach();
		ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
		ctx.clearRect(0, 0, size.w, size.h);
		drawGalaxy(view.k);
		planets.forEach(function (p) { if (!landmark(p)) drawPlanet(p, view.k); });
		shown = []; away = 0;
		flights.forEach(function (f) {
			var where = kept(f) ? state(f, at) : null;
			if (where && here(f)) shown.push({ f: f, where: where });
			else if (where) away++;
		});
		var paths = shown.length <= 120 || !!filter;
		shown.forEach(function (x) { drawFlight(x, paths); });
		planets.forEach(function (p) { if (landmark(p)) drawLandmark(p, view.k); });
		hot = [];
		fights.forEach(function (x) {
			var gap = Math.abs(x.at - at);
			if (gap < width && x.flight.to[0] === galaxy && kept(x.flight)) hot.push({ fight: x, power: 1 - gap / width });
		});
		hot.forEach(drawFight);
		if (range) { $('fmapClock').textContent = date(at); drawLine(); }
	}

	/* ---------- timeline: the fleets in the air, the attacks in red ---------- */
	var bars = [];
	function histogram() {
		var n = 160, width = (to - from) / n;
		bars = new Array(n).fill(0);
		flights.forEach(function (f) {
			if (!kept(f)) return;
			var a = Math.max(0, Math.floor((f.start - from) / width)), b = Math.min(n - 1, Math.floor((f.home - from) / width));
			for (var i = a; i <= b; i++) bars[i]++;
		});
	}
	function drawLine() {
		var c = line.getContext('2d'), ratio = window.devicePixelRatio || 1, w = line.clientWidth, h = line.clientHeight, top = Math.max.apply(null, bars.concat(1));
		var rw = Math.round(w * ratio), rh = Math.round(h * ratio), x = (at - from) / (to - from) * w;
		if (line.width !== rw || line.height !== rh) { line.width = rw; line.height = rh; }
		c.setTransform(ratio, 0, 0, ratio, 0, 0); c.clearRect(0, 0, w, h);
		c.fillStyle = '#2f4d70';
		bars.forEach(function (n, i) { var b = n / top * (h - 12); c.fillRect(i * w / bars.length, h - b, Math.max(1, w / bars.length - 1), b); });
		c.fillStyle = '#ff6b6b';
		fights.forEach(function (f) { if (f.at >= from && f.flight.mission !== 15 && kept(f.flight)) c.fillRect((f.at - from) / (to - from) * w, 0, 2, 9); });
		c.fillStyle = '#fff'; c.fillRect(x - 1, 0, 2, h);
		line.setAttribute('aria-valuemin', from); line.setAttribute('aria-valuemax', to);
		line.setAttribute('aria-valuenow', Math.round(at)); line.setAttribute('aria-valuetext', date(at));
	}
	function seek(t) { at = Math.max(from, Math.min(to, t)); refresh(); }
	var last = 0, lastList = 0;
	function play(on) {
		playing = on;
		$('fmapPlay').textContent = on ? '❚❚' : '▶';
		$('fmapPlay').setAttribute('aria-label', on ? T.pause : T.play);
		if (!on) return;
		if (at >= to) at = from;
		last = performance.now();
		requestAnimationFrame(tick);
	}
	function tick(ms) {
		if (!playing) return;
		at = Math.min(to, at + Math.max(0, ms - last) / 1000 * speed);
		last = ms;
		draw();
		if (ms - lastList > 500) { lastList = ms; list(); }
		if (at >= to) play(false); else requestAnimationFrame(tick);
	}

	/* ---------- side panel ---------- */
	var panel = null, listKey = '';
	function refresh() { draw(); list(); }
	function row(f, note) {
		return el('button', { type: 'button', className: 'row', kind: KINDS[f.kind][0], on: function () { openFlight(f); } },
			nameOf(f.owner) + ' · ' + cfg.missions[f.mission], el('small', {}, coords(f.from) + ' → ' + coords(f.to) + (note ? ' · ' + note : '')));
	}
	function fightRow(x) {
		return el('button', { type: 'button', className: 'row', kind: '#ff4d4d', on: function () { openFight(x); } }, versus(x.flight), el('small', {}, coords(x.flight.to) + ' · ' + time(x.at)));
	}
	var versus = function (f) { return nameOf(f.owner) + ' → ' + (f.mission === 15 ? T.expedition : nameOf(f.target)); };
	var items = function (rows) { return el('ol', {}, rows.map(function (r) { return el('li', {}, r); })); };
	/** The next thing that happens to the fleet. */
	function step(x) {
		var f = x.f;
		if (x.where.back) return [f.home, T.returns];
		if (x.where.stay) return [f.leave, f.flags & DESTROYED ? T.lost : T.leaves];
		return f.flags & RECALLED && f.leave < f.arrive ? [f.leave, T.recalled] : [f.arrive, T.arrives];
	}
	function list() {
		if (panel) return;
		var rows = shown.map(function (x) { return { f: x.f, next: step(x) }; }).sort(function (a, b) { return a.next[0] - b.next[0]; });
		var key = [rows.length, away, rows.slice(0, 80).map(function (r) { return r.f.id + r.next[1]; }), hot.map(function (h) { return h.fight.rid; })].join('|');
		if (key === listKey) return;
		listKey = key;
		side.replaceChildren(el('h2', {}, T.inFlight, el('span', {}, nf.format(rows.length) + (away ? ' / ' + nf.format(rows.length + away) : ''))));
		if (hot.length) side.append(el('h3', {}, T.fights), items(hot.slice(-12).map(function (h) { return fightRow(h.fight); })), el('h3', {}, T.flights));
		side.append(rows.length ? items(rows.slice(0, 80).map(function (r) { return row(r.f, r.next[1] + ' ' + time(r.next[0])); })) : el('p', {}, T.empty));
	}
	function open(title) {
		panel = {}; listKey = '';
		side.replaceChildren(el('h2', {}, title, el('button', { type: 'button', className: 'close', 'aria-label': T.close, on: close }, '×')));
		side.scrollTop = 0;
		return panel;
	}
	function close() { panel = null; selected = null; refresh(); }
	function table(rows) { return el('table', {}, rows.map(function (r) { return el('tr', {}, r.map(function (c) { return el('td', {}, c); })); })); }
	var amounts = function (named) { return table(Object.values(named).map(function (n) { return [n[0], nf.format(n[1])]; })); };
	function player(id) { return players[id] ? el('a', { href: 'admin.php?page=accountdata&id_u=' + id }, nameOf(id)) : nameOf(id); }

	function openFlight(f) {
		var mine = open(cfg.missions[f.mission]), rows = [[T.player, player(f.owner)], [T.from, coords(f.from)], [T.to, coords(f.to)]];
		selected = f;
		if (!here(f)) show(f.from[0]);
		if (f.target && f.target !== f.owner) rows.push([T.target, player(f.target)]);
		rows.push([T.departure, time(f.start)], [T.arrival, time(f.arrive)]);
		if (f.flags & RECALLED) rows.push([T.recall, time(f.leave)]);
		else if (f.leave > f.arrive) rows.push([T.stayEnd, time(f.leave)]);
		if (!(f.flags & (ONE_WAY | DESTROYED))) rows.push([T.back, time(f.home)]);
		side.append(table(rows));
		if (f.flags & DESTROYED) side.append(el('p', { className: 'lost' }, T.destroyed));
		if (f.fights.length) side.append(items(f.fights.map(fightRow)));
		if (!range) side.append(el('p', {}, el('a', { href: 'admin.php?page=fleets&view=list#fleet' + f.id }, T.inList)));
		draw();
		get({ mode: 'cargo', id: f.id }).then(function (d) {
			if (panel !== mine || !d.ships) return;
			if (!(f.flags & DESTROYED)) side.append(el('h3', {}, f.fights.length ? T.shipsAfter : T.ships), amounts(d.ships));
			if (Object.keys(d.cargo).length) side.append(el('h3', {}, T.cargo), amounts(d.cargo));
		}).catch(function () { if (panel === mine) side.append(el('p', {}, T.error)); });
	}
	function openFight(x) {
		var mine = open(T.fight);
		selected = x.flight;
		if (x.flight.to[0] !== galaxy) show(x.flight.to[0]);
		side.append(el('p', {}, coords(x.flight.to) + ' · ' + time(x.at)));
		draw();
		get({ mode: 'fight', rid: x.rid }).then(function (d) {
			if (panel !== mine) return;
			if (!d.sides) { side.append(el('p', {}, d.refused || T.error)); return; }
			side.append(el('p', {}, el('strong', {}, T['won_' + d.result] || T.won_w)));
			d.sides.forEach(function (s, i) {
				side.append(el('h3', {}, (i ? T.defender : T.attacker) + ' · ' + (s.names || T.nobody)),
					table(s.ships.map(function (r) { return [r[0], el('span', {}, nf.format(r[1]) + ' → ', el('span', { className: r[2] < r[1] ? 'lost' : '' }, nf.format(r[2])))]; })),
					el('p', {}, T.losses + ' ' + nf.format(s.lost)));
			});
			if (Object.keys(d.loot).length) side.append(el('h3', {}, T.loot), amounts(d.loot));
			if (Object.keys(d.debris).length) side.append(el('h3', {}, T.debris), amounts(d.debris));
			side.append(el('p', {}, el('a', { href: 'game.php?page=raport&raport=' + x.rid, target: '_blank', rel: 'noopener' }, T.report)), row(x.flight));
		}).catch(function () { if (panel === mine) side.append(el('p', {}, T.error)); });
	}
	function openPlanet(p) {
		var key = coords(p.c), near = function (c) { return coords(c) === key; };
		open(key);
		byPlace[key].forEach(function (q) { side.append(table([[q.c[3] === 3 ? T.moon : q.lair ? T.lair : T.planet, q.name], [T.player, player(q.owner)]].concat(q.trip && !range && at < q.trip[0] ? [[T.arrival, time(q.trip[0])]] : []))); });
		var past = fights.filter(function (x) { return near(x.flight.to) && x.flight.mission !== 15; }).slice(-15).reverse();
		var air = shown.filter(function (x) { return near(x.f.from) || near(x.f.to); }).slice(0, 40);
		if (past.length) side.append(el('h3', {}, T.fights), items(past.map(fightRow)));
		if (air.length) side.append(el('h3', {}, T.inFlight), items(air.map(function (x) { var n = step(x); return row(x.f, n[1] + ' ' + time(n[0])); })));
	}

	/* ---------- pointer ---------- */
	function under(x, y, slack) {
		var layers = [
			hot.map(function (h) { return [h.on, h.r, { fight: h.fight }]; }),
			planets.filter(landmark).map(function (p) { return [p.on, 8, { planet: p }]; }),
			shown.map(function (s) { return [s.on, 8, { flight: s.f }]; }),
			planets.map(function (p) { return [p.on, 6, { planet: p }]; }),
			gates.map(function (g) { return [g.on, 34, { gate: g.g }]; })
		];
		for (var i = 0; i < layers.length; i++) {
			var best = null, least = Infinity;
			layers[i].forEach(function (l) {
				var d = l[0] ? Math.hypot(l[0].x - x, l[0].y - y) : Infinity;
				if (d <= l[1] + slack && d < least) { least = d; best = l[2]; }
			});
			if (best) return best;
		}
		return null;
	}
	var pointers = new Map(), moved = 0, pinch = 0;
	function local(e) { var b = canvas.getBoundingClientRect(); return { x: e.clientX - b.left, y: e.clientY - b.top }; }
	canvas.addEventListener('pointerdown', function (e) {
		canvas.setPointerCapture(e.pointerId);
		pointers.set(e.pointerId, local(e));
		if (pointers.size === 1) moved = 0;
		pinch = 0; tip.hidden = true;
	});
	canvas.addEventListener('pointermove', function (e) {
		var p = local(e), old = pointers.get(e.pointerId);
		if (!old) { if (e.pointerType !== 'touch') point(p); return; }
		pointers.set(e.pointerId, p);
		if (pointers.size === 2) {
			var two = Array.from(pointers.values()), d = Math.hypot(two[0].x - two[1].x, two[0].y - two[1].y);
			if (pinch) zoom(d / pinch, (two[0].x + two[1].x) / 2, (two[0].y + two[1].y) / 2);
			pinch = d; moved = 99;
			return;
		}
		moved += Math.abs(p.x - old.x) + Math.abs(p.y - old.y);
		if (moved > 5) { view.x += p.x - old.x; view.y += p.y - old.y; canvas.classList.add('is-drag'); draw(); }
	});
	function point(p) {
		var hit = under(p.x, p.y, 3), was = hover;
		hover = hit && hit.flight || null;
		canvas.classList.toggle('is-hot', !!hit);
		tip.hidden = !hit || !!hit.gate;
		if (hit && !hit.gate) {
			var f = hit.flight, q = hit.planet;
			tip.textContent = hit.fight ? T.fight + ' · ' + versus(hit.fight.flight)
				: f ? cfg.missions[f.mission] + ' · ' + nameOf(f.owner) + ' · ' + coords(f.from) + ' → ' + coords(f.to)
				: coords(q.c) + ' · ' + q.name + ' · ' + nameOf(q.owner);
			tip.style.left = Math.max(4, Math.min(p.x + 14, size.w - tip.offsetWidth - 8)) + 'px';
			tip.style.top = Math.max(4, Math.min(p.y + 14, size.h - tip.offsetHeight - 8)) + 'px';
		}
		if (was !== hover && !playing) draw();
	}
	function release(e) {
		var p = pointers.get(e.pointerId);
		pointers.delete(e.pointerId);
		canvas.classList.remove('is-drag');
		if (!p || e.type === 'pointercancel' || moved > 5) return;
		var hit = under(p.x, p.y, e.pointerType === 'touch' ? 12 : 3);
		if (!hit) { if (panel) close(); return; }
		if (hit.gate) { show(hit.gate); refresh(); return; }
		if (hit.fight) openFight(hit.fight); else if (hit.flight) openFlight(hit.flight); else openPlanet(hit.planet);
		if (window.matchMedia('(max-width:900px)').matches) side.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
	}
	canvas.addEventListener('pointerup', release);
	canvas.addEventListener('pointercancel', release);
	canvas.addEventListener('pointerleave', function () { tip.hidden = true; });
	canvas.addEventListener('wheel', function (e) { e.preventDefault(); var p = local(e); zoom(Math.exp(-e.deltaY * 0.0015), p.x, p.y); }, { passive: false });
	canvas.addEventListener('dblclick', function (e) { var p = local(e); zoom(4, p.x, p.y); });
	canvas.addEventListener('keydown', function (e) {
		var move = { ArrowLeft: [60, 0], ArrowRight: [-60, 0], ArrowUp: [0, 60], ArrowDown: [0, -60] }[e.key];
		if (move) { view.x += move[0]; view.y += move[1]; draw(); }
		else if (e.key === '+') zoom(1.4, size.w / 2, size.h / 2);
		else if (e.key === '-') zoom(1 / 1.4, size.w / 2, size.h / 2);
		else return;
		e.preventDefault();
	});
	root.querySelector('.fmap-zoom').addEventListener('click', function (e) {
		var z = e.target.dataset.zoom;
		if (z === '0') { fit(); draw(); } else if (z) zoom(z > 0 ? 1.6 : 1 / 1.6, size.w / 2, size.h / 2);
	});
	var toTime = function (e) { var b = line.getBoundingClientRect(); seek(from + (e.clientX - b.left) / b.width * (to - from)); };
	line.addEventListener('pointerdown', function (e) { line.setPointerCapture(e.pointerId); toTime(e); });
	line.addEventListener('pointermove', function (e) { if (e.buttons) toTime(e); });
	line.addEventListener('keydown', function (e) {
		var d = { ArrowLeft: -600, ArrowRight: 600, PageDown: -21600, PageUp: 21600 }[e.key];
		if (d) { seek(at + d); e.preventDefault(); }
	});

	/* ---------- controls ---------- */
	$('fmapPlay').addEventListener('click', function () { play(!playing); });
	$('fmapSpeed').addEventListener('change', function () { speed = Number(this.value); refresh(); });
	$('fmapRange').addEventListener('click', function (e) {
		var button = e.target;
		if (!button.dataset.range) return;
		generation++; play(false); panel = null; selected = hover = null; listKey = '';
		range = Number(button.dataset.range);
		[].forEach.call(this.children, function (b) { b.classList.toggle('is-active', b === button); });
		$('fmapTime').hidden = !range;
		if (range) loadRange(range); else { at = now(); loadLive(); }
	});
	Object.keys(KINDS).forEach(function (k) {
		$('fmapKinds').append(el('button', { type: 'button', kind: KINDS[k][0], 'aria-pressed': 'true', on: function () {
			hidden[k] = !hidden[k];
			this.setAttribute('aria-pressed', String(!hidden[k]));
			if (range) histogram();
			refresh();
		} }, T['kind_' + k]));
	});
	$('fmapGalaxy').append(el('span', {}, T.galaxy));
	for (var n = 1; n <= cfg.maxGalaxy; n++) {
		$('fmapGalaxy').append(el('button', { type: 'button', className: n === 1 ? 'is-active' : '', on: (function (g) { return function () { show(g); refresh(); }; })(n), 'aria-label': T.galaxy + ' ' + n }, String(n)));
	}
	$('fmapSearch').addEventListener('input', function () {
		var v = this.value.trim().toLowerCase(), m = /^(\d+):(\d+)(?::(\d+))?$/.exec(v), ids = Object.keys(players);
		filter = null;
		if (m && +m[1] >= 1 && +m[1] <= cfg.maxGalaxy && +m[2] >= 1 && +m[2] <= cfg.maxSystem) {
			centre([+m[1], +m[2], 0, 1], Math.min(size.w, size.h) / 13);
			if (m[3] && byPlace[v]) openPlanet(byPlace[v][0]); else close();
			return;
		}
		if (v && !/^\d+:/.test(v)) {
			// The exact player or [alliance]; else every name holding the text.
			var exact = ids.filter(function (id) { return players[id][0].toLowerCase() === v || players[id][1] && '[' + players[id][1].toLowerCase() + ']' === v; });
			filter = new Set((exact.length ? exact : ids.filter(function (id) { return players[id][0].toLowerCase().indexOf(v) >= 0; })).map(Number));
		}
		if (range) histogram();
		refresh();
	});

	/* ---------- start ---------- */
	new ResizeObserver(function () {
		var ratio = window.devicePixelRatio || 1, box = canvas.parentNode, first = !size.w;
		size = { w: box.clientWidth, h: box.clientHeight };
		canvas.width = Math.round(size.w * ratio); canvas.height = Math.round(size.h * ratio);
		layout();
		if (first || view.k < 1.2 * Math.min(size.w, size.h) / 1000) fit();
		draw();
	}).observe(canvas.parentNode);

	at = now();
	say(T.loading);
	function loadUniverse() { return get({ mode: 'universe' }).then(function (d) {
		var names = {};
		players = d.players; planets = []; byPlace = {}; byId = {}; systems = {};
		d.planets.forEach(function (p) {
			var o = { id: p[0], owner: p[1], c: [p[2], p[3], p[4], p[5]], name: p[6], lair: p[7], role: p[8], trip: p[9] }, key = coords(o.c);
			o.at = place(o.c);
			planets.push(o); byId[o.id] = o;
			(byPlace[key] = byPlace[key] || []).push(o);
			systems[p[2] + ':' + p[3]] = true;
		});
		Object.keys(players).forEach(function (id) {
			names[players[id][0]] = 1;
			if (players[id][1]) names['[' + players[id][1] + ']'] = 1;
		});
		$('fmapNames').replaceChildren.apply($('fmapNames'), Object.keys(names).map(function (v) { return el('option', { value: v }); }));
	}); }
	loadUniverse().then(function () { return range ? refresh() : loadLive(); }).catch(function () { say(T.error); });
	setInterval(function () { if (!range && !document.hidden) { at = now(); refresh(); } }, 1000);
	setInterval(function () { if (!range && !document.hidden) loadLive(); }, 30000);
	setInterval(function () { if (!range && !document.hidden) loadUniverse().catch(function () {}); }, 300000);
})();
