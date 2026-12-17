$(function () {
	'use strict';
	const root = document.querySelector('.xp');
	if (!root) return;

	function showLatest() {
		root.querySelectorAll('.xp-dense').forEach(chart => {
			const scroll = chart.parentElement;
			scroll.scrollLeft = scroll.scrollWidth;
		});
	}

	function unit(value) {
		root.classList.toggle('xp-in-points', value === 'points');
		root.querySelectorAll('[data-unit]').forEach(button => {
			button.setAttribute('aria-pressed', button.dataset.unit === value);
		});
		showLatest();
		root.querySelectorAll('output').forEach(el => { el.textContent = ''; });
	}
	try {
		if (localStorage.getItem('expeditions.unit') === 'points') unit('points');
	} catch (_) {}

	function inspectDay(event) {
		const day = event.target.closest('.xp-chart button');
		if (day) day.closest('.xp-plot').querySelector('output').textContent = day.title;
	}
	root.addEventListener('focusin', inspectDay);
	root.addEventListener('pointerover', inspectDay);
	root.addEventListener('click', event => {
		const button = event.target.closest('button');
		if (!button) return;
		const data = button.dataset;
		if (data.unit) {
			unit(data.unit);
			try { localStorage.setItem('expeditions.unit', data.unit); } catch (_) {}
		} else if (data.range) {
			root.querySelectorAll('[data-range]').forEach(b => b.setAttribute('aria-pressed', b === button));
			root.querySelectorAll('[data-period]').forEach(el => { el.hidden = el.dataset.period !== data.range; });
			showLatest();
		} else if (button.hasAttribute('aria-controls')) {
			const log = document.getElementById(button.getAttribute('aria-controls'));
			log.hidden = !log.hidden;
			button.setAttribute('aria-expanded', !log.hidden);
		} else if (data.delete || button.hasAttribute('data-delete-read')) {
			remove(button);
		} else if (data.report || button.hasAttribute('data-all')) {
			read(button);
		} else {
			inspectDay(event);
		}
	});

	async function remove(button) {
		const id = button.dataset.delete;
		const params = new URLSearchParams({token: root.dataset.token});
		if (id) params.set('id', id);
		else params.set('read', '1');
		button.disabled = true;
		try {
			const response = await fetch('game.php?page=expeditions&mode=delete&ajax=1', {method: 'POST', body: params});
			const result = await response.json();
			if (!result) throw new Error();
			if (!id) {
				location.reload();
				return;
			}
			button.closest('.xp-report').remove();
			const count = root.querySelector('[data-count]');
			count.textContent = Math.max(0, Number(count.textContent) - result.deleted);
			if (!root.querySelector('.xp-report:not(.xp-head)')) location.reload();
		} catch (_) {
			button.disabled = false;
			RisistarDialog.alert(root.dataset.error);
		}
	}

	let reading = false;
	async function read(button) {
		if (reading) return;
		reading = true;
		const id = button.dataset.report;
		try {
			const params = new URLSearchParams({token: root.dataset.token});
			if (id) params.set('id', id);
			else params.set('all', '1');
			const response = await fetch('game.php?page=expeditions&mode=read&ajax=1', {method: 'POST', body: params});
			const result = await response.json();
			if (!result) throw new Error();
			root.querySelectorAll('.xp-unread').forEach(row => {
				if (!id || row.querySelector('[data-report="' + id + '"]')) row.classList.remove('xp-unread');
			});
			document.querySelectorAll('.nav-expeditions .nav-badge').forEach(badge => {
				if (result.unread) badge.textContent = result.unread;
				else badge.remove();
			});
			// Each header action shows only when it has something to do.
			root.querySelector('[data-all]').hidden = !result.unread;
			root.querySelector('[data-delete-read]').hidden = false;
			if (id) {
				$('<div class="xp-dialog">').html(result.text).dialog({
					title: root.dataset.title, modal: true, width: Math.min(640, window.innerWidth - 28),
					maxHeight: Math.floor(window.innerHeight * 0.8), resizable: false,
					close() { $(this).dialog('destroy').remove(); reading = false; }
				});
			} else reading = false;
		} catch (_) {
			reading = false;
			RisistarDialog.alert(root.dataset.error);
		}
	}

	const flights = root.querySelectorAll('article[data-remaining]');
	if (!flights.length) return;
	const start = Date.now();
	function tick() {
		const elapsed = Math.floor((Date.now() - start) / 1000);
		flights.forEach(flight => {
			const n = Math.max(0, Number(flight.dataset.remaining) - elapsed);
			const time = GetRestTimeFormat(n);
			// A time with its own countdown (the journal's next hour) shows it instead of the flight's.
			flight.querySelectorAll('time').forEach(el => {
				el.textContent = el.dataset.remaining === undefined ? time : GetRestTimeFormat(Math.max(0, Number(el.dataset.remaining) - elapsed));
			});
			if (!n && !reading && !document.hidden && elapsed >= 5) location.reload();
		});
	}
	tick();
	setInterval(tick, 1000);
});
