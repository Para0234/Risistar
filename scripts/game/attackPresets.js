(function () {
	'use strict';
	const dialog = document.getElementById('attack-choice');
	if (!dialog || !dialog.showModal) return;

	function savedAttacks() {
		try {
			const saved = JSON.parse(localStorage.getItem('risistar_fleet_presets_' + dialog.dataset.key));
			return saved.filter(p => p && p.mission === 1 && p.ships &&
				Object.keys(p.ships).length && Object.entries(p.ships).every(([id,n]) =>
					/^\d+$/.test(id) && Number.isSafeInteger(n) && n > 0));
		} catch (_) { return []; }
	}

	const picker = document.getElementById('sim-preset');
	if (picker) {
		const saved = savedAttacks();
		for (const preset of saved) picker.add(new Option(preset.name, picker.options.length));
		picker.hidden = !saved.length;
		picker.onchange = () => {
			const preset = saved[picker.selectedIndex - 1];
			picker.selectedIndex = 0;
			if (preset) window.simForm.loadAttack(preset);
		};
	}

	function prepare(query, preset) {
		const form = document.createElement('form');
		form.method = 'post';
		form.action = 'game.php?page=fleetStep2';
		const fields = {
			quick_preset: 1, target_mission: 1, speed: preset.speed,
			galaxy: query.get('galaxy'), system: query.get('system'),
			planet: query.get('planet'), type: query.get('planettype')
		};
		for (const [id, qty] of Object.entries(preset.ships)) fields['ship' + id] = qty;
		for (const [name, value] of Object.entries(fields)) {
			const input = document.createElement('input');
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			form.append(input);
		}
		dialog.close();
		document.body.append(form);
		form.submit();
		form.remove();
	}

	document.addEventListener('click', function (e) {
		const link = e.target.closest('a.spy-action-attack, a[data-attack-choice]');
		if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || !link.href) return;
		const q = new URL(link.href).searchParams;
		if (!['1','3'].includes(q.get('planettype'))) return;
		const coords = ['galaxy','system','planet'].map(k => q.get(k));
		if (!coords.every(c => Number(c) > 0)) return;
		const presets = link.id === 'sim-attack'
			? link.simulatedFleets || []
			: savedAttacks().filter(p => p.spy);
		if (!presets.length) return;
		e.preventDefault();
		e.stopPropagation();
		document.getElementById('attack-title').textContent =
			(q.get('planettype') === '3' ? 'Lune' : 'Planète') + ' [' + coords.join(':') + ']';
		document.getElementById('attack-manual').href = link.href;
		const list = document.getElementById('attack-options');
		list.replaceChildren();
		for (const preset of presets) {
			const button = document.createElement('button');
			button.type = 'button';
			button.textContent = preset.name;
			const meta = document.createElement('small');
			meta.textContent = Object.values(preset.ships).reduce((a,b) => a+b, 0).toLocaleString('fr-FR') + ' v. · ' + (preset.speed * 10) + ' %';
			button.append(meta);
			button.onclick = () => prepare(q, preset);
			list.append(button);
		}
		dialog.showModal();
	}, true);
})();
