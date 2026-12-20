function fleetParseAmount(value) {
	var n = parseInt(String(value).replace(/[.\s\u00a0\u202f]/g, ''), 10);
	return isNaN(n) ? 0 : n;
}

function fleetSyncRange(input) {
	var range = $(input).closest('.fleet-ship-qty').find('.fleet-ship-range')[0];
	if (!range) {
		return;
	}
	var max = parseInt(range.max, 10) || 0;
	var n = fleetParseAmount(input.value);
	if (n < 0) {
		n = 0;
	}
	if (n > max) {
		n = max;
	}
	range.value = String(n);
	range.style.setProperty('--factor', (max > 0 ? (n / max) * 100 : 0) + '%');
}

function fleetSyncInput(range) {
	var input = $(range).closest('.fleet-ship-qty').find('input[name^="ship"]')[0];
	if (!input) {
		return;
	}
	input.value = range.value;
	var max = parseInt(range.max, 10) || 0;
	var n = parseInt(range.value, 10) || 0;
	range.style.setProperty('--factor', (max > 0 ? (n / max) * 100 : 0) + '%');
}

(function () {
	'use strict';
	var MAX_PRESETS = 15;

	function initFleetPresets() {
		var box = document.getElementById('fleet-presets-box');
		var modal = document.getElementById('fleet-presets-modal');
		if (!box || !modal || !window.localStorage) {
			return;
		}
		var userKey = box.getAttribute('data-user-key') || '';
		var hiddenKey = 'risistar_fleet_presets_hidden_' + userKey;
		var storeKey = 'risistar_fleet_presets_' + userKey;

		try {
			if (window.localStorage.getItem(hiddenKey) === '1') {
				return;
			}
		} catch (e) {
			return;
		}
		box.hidden = false;

		var planets = [];
		var ships = [];
		try {
			planets = JSON.parse((document.getElementById('fleet-presets-bootstrap') || {}).textContent || '[]');
			ships = JSON.parse((document.getElementById('fleet-presets-ships') || {}).textContent || '[]');
		} catch (e) {}

		var listEl = document.getElementById('fleet-presets-list');
		var savedEl = document.getElementById('fleet-presets-saved');
		var launchForm = document.getElementById('fleet-preset-launch-form');
		var launchShipsEl = document.getElementById('fleet-preset-launch-ships');
		var form = document.getElementById('fleet-preset-form');
		var editIdxEl = document.getElementById('fp-edit-index');
		var nameEl = document.getElementById('fp-name');
		var destSel = document.getElementById('fp-dest-select');
		var missionEl = document.getElementById('fp-mission');
		var speedEl = document.getElementById('fp-speed');
		var speedLabelEl = document.getElementById('fp-speed-label');

		function setSpeed(value) {
			speedEl.value = String(fleetSpeedIndex(speedEl, value));
			setFleetSpeedSlider(speedEl, speedLabelEl);
		}
		speedEl.addEventListener('input', function () {
			setFleetSpeedSlider(speedEl, speedLabelEl);
		});
		var shipsGrid = document.getElementById('fp-ships-grid');
		var saveBtn = document.getElementById('fp-save-btn');

		function loadPresets() {
			try {
				var raw = window.localStorage.getItem(storeKey);
				var parsed = raw ? JSON.parse(raw) : [];
				return Array.isArray(parsed) ? parsed.slice(0, MAX_PRESETS) : [];
			} catch (e) {
				return [];
			}
		}

		function savePresets(arr) {
			try {
				window.localStorage.setItem(storeKey, JSON.stringify(arr.slice(0, MAX_PRESETS)));
			} catch (e) {}
		}

		function coordLabel(p) {
			if (p.mission === 1) return 'Attaque · ' + (p.speed * 10) + ' %';
			return '[' + p.galaxy + ':' + p.system + ':' + p.planet + ']' + (Number(p.type) === 3 ? ' (L)' : '');
		}

		function populateDestSelect() {
			destSel.innerHTML = '';
			planets.forEach(function (pl) {
				var opt = document.createElement('option');
				opt.value = destination(pl);
				opt.textContent = pl.name + (Number(pl.type) === 3 ? ' (L)' : '') + ' [' + pl.galaxy + ':' + pl.system + ':' + pl.planet + ']';
				destSel.appendChild(opt);
			});
		}

		function destination(p) {
			return [p.galaxy, p.system, p.planet, p.type || 1].join(':');
		}

		var attack = false;
		var share = document.getElementById('fp-spy');
		function switchTab(value) {
			attack = value;
			document.getElementById('fp-internal').setAttribute('aria-pressed', String(!attack));
			document.getElementById('fp-attack').setAttribute('aria-pressed', String(attack));
			document.getElementById('fp-share').hidden = !attack;
			document.getElementById('fp-hint').textContent = attack ? 'Composition' : 'Tout à zéro = sélection en cours';
			nameEl.placeholder = attack ? 'Ex. Raid léger' : 'Ex. Rapatriement';
			destSel.closest('label').hidden = missionEl.closest('label').hidden = attack;
			resetEditor();
			renderModalList();
		}
		document.getElementById('fp-internal').onclick = function () { switchTab(false); };
		document.getElementById('fp-attack').onclick = function () { switchTab(true); };
		function updateGroups() {
			shipsGrid.querySelectorAll('details').forEach(function (group) {
				var total = 0;
				group.querySelectorAll('input').forEach(function (el) { total += Number(el.value) || 0; });
				group.querySelector('summary').textContent = group.dataset.label + (total ? ' · ' + total.toLocaleString('fr-FR') : '');
			});
		}
		shipsGrid.addEventListener('input', updateGroups);
		function populateShipsGrid(selectedMap) {
			shipsGrid.innerHTML = '';
			var shown = 0;
			var groups = new Map();
			shipsGrid.classList.toggle('fp-grouped', attack);
			ships.forEach(function (sh) {
				var savedQty = (selectedMap && Number(selectedMap[sh.id]) > 0) ? Number(selectedMap[sh.id]) : 0;
				// Keep existing selections editable, including ships no longer offered.
				if (!savedQty && !(attack ? sh.group : sh.cargo)) {
					return;
				}
				shown++;
				var row = document.createElement('label');
				row.className = 'fp-ship-row';
				var span = document.createElement('span');
				span.textContent = sh.name;
				var inp = document.createElement('input');
				inp.type = 'number';
				inp.inputMode = 'numeric';
				inp.min = '0';
				inp.step = '1';
				inp.setAttribute('data-fp-ship', String(sh.id));
				inp.value = String(savedQty);
				row.appendChild(span);
				row.appendChild(inp);
				var label = sh.group || 'Déjà sélectionnés';
				if (attack && !groups.has(label)) {
					var group = document.createElement('details');
					group.dataset.label = label;
					group.appendChild(document.createElement('summary'));
					shipsGrid.appendChild(group);
					groups.set(label, group);
				}
				(attack ? groups.get(label) : shipsGrid).appendChild(row);
			});
			updateGroups();
			if (shown === 0) {
				var none = document.createElement('span');
				none.className = 'fleet-presets-empty';
				none.textContent = 'Aucun vaisseau présent sur cette planète.';
				shipsGrid.appendChild(none);
			}
		}

		function launchPreset(preset) {
			if (preset.mission === 1) {
				var target = document.querySelector('form[action="?page=fleetStep1"]');
				if (!target || Object.keys(preset.ships).some(function (id) {
					return !ships.some(function (s) { return s.id == id && s.available >= preset.ships[id]; });
				})) return fleetError(box, 'Flotte indisponible sur cet astre.');
				launchForm.action = 'game.php?page=fleetStep1';
				preset = Object.assign({}, preset);
				['galaxy','system','planet','type'].forEach(function (k) { preset[k] = target.elements[k].value; });
			} else {
				if (!planets.some(function (pl) { return destination(pl) === destination(preset); })) {
					return fleetError(box, 'Modifiez ce raccourci pour choisir une de vos planètes ou lunes.');
				}
				launchForm.action = 'game.php?page=fleetStep2';
			}
			var useSelection = !Object.keys(preset.ships || {}).length;
			launchShipsEl.innerHTML = '';
			ships.forEach(function (sh) {
				var input = document.getElementById('ship' + sh.id + '_input');
				var want = useSelection ? (input ? fleetParseAmount(input.value) : 0) : parseInt(preset.ships[sh.id], 10);
				var amount = Math.min(want || 0, sh.available);
				if (amount > 0) {
					var field = document.createElement('input');
					field.type = 'hidden';
					field.name = 'ship' + sh.id;
					field.value = String(amount);
					launchShipsEl.appendChild(field);
				}
			});
			if (!launchShipsEl.childElementCount) {
				var notice = document.querySelector('.fleet-ships-go .fleet-error');
				if (useSelection && notice) {
					fleetError(notice.parentNode, notice.dataset.message);
				} else {
					fleetError(box, 'Aucun vaisseau disponible sur cette planète pour ce raccourci.');
				}
				return;
			}
			launchForm.elements.galaxy.value = String(preset.galaxy);
			launchForm.elements.system.value = String(preset.system);
			launchForm.elements.planet.value = String(preset.planet);
			launchForm.elements.type.value = String(preset.type || 1);
			launchForm.elements.speed.value = String(fleetSpeeds(speedEl)[fleetSpeedIndex(speedEl, preset.speed || 10)]);
			launchForm.elements.target_mission.value = String(preset.mission || 3);
			launchForm.submit();
		}

		function resetEditor() {
			form.querySelector('.fleet-error').textContent = '';
			editIdxEl.value = '-1';
			share.checked = attack;
			nameEl.value = '';
			if (destSel.options.length > 0) {
				destSel.selectedIndex = 0;
			}
			missionEl.value = '3';
			setSpeed(10);
			populateShipsGrid({});
			saveBtn.textContent = 'Enregistrer';
		}

		function loadIntoEditor(index, preset) {
			form.querySelector('.fleet-error').textContent = '';
			editIdxEl.value = String(index);
			share.checked = !!preset.spy;
			nameEl.value = preset.name || '';
			if (!attack) destSel.value = destination(preset);
			missionEl.value = String(preset.mission || 3);
			setSpeed(preset.speed || 10);
			populateShipsGrid(preset.ships || {});
			saveBtn.textContent = 'Mettre à jour';
		}

		function renderBar() {
			var presets = loadPresets();
			listEl.innerHTML = '';
			if (!presets.length) {
				listEl.hidden = true;
				box.classList.add('is-empty');
				return;
			}
			listEl.hidden = false;
			box.classList.remove('is-empty');
			presets.forEach(function (pr) {
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'fleet-preset-btn';
				var title = document.createElement('span');
				title.className = 'fleet-preset-name';
				title.textContent = pr.name;
				var meta = document.createElement('span');
				meta.className = 'fleet-preset-meta';
				// The card shows the name and the destination only.
				meta.textContent = coordLabel(pr);
				btn.appendChild(title);
				btn.appendChild(meta);
				btn.addEventListener('click', function () {
					launchPreset(pr);
				});
				listEl.appendChild(btn);
			});
		}

		function renderModalList() {
			var presets = loadPresets();
			savedEl.innerHTML = '';
			if (!presets.some(function (pr) { return (pr.mission === 1) === attack; })) {
				var p = document.createElement('p');
				p.className = 'fleet-presets-empty';
				p.textContent = 'Aucun raccourci enregistré.';
				savedEl.appendChild(p);
				return;
			}
			presets.forEach(function (pr, idx) {
				if ((pr.mission === 1) !== attack) return;
				var item = document.createElement('div');
				item.className = 'fp-saved-row';
				var info = document.createElement('div');
				info.className = 'fp-saved-info';
				var strong = document.createElement('strong');
				strong.textContent = pr.name;
				var small = document.createElement('span');
				small.textContent = ' ' + coordLabel(pr);
				info.appendChild(strong);
				info.appendChild(small);

				var btns = document.createElement('div');
				btns.className = 'fp-saved-btns';
				var editBtn = document.createElement('button');
				editBtn.type = 'button';
				editBtn.className = 'fp-btn-ghost';
				editBtn.textContent = 'Éditer';
				editBtn.addEventListener('click', function () {
					loadIntoEditor(idx, pr);
				});
				var delBtn = document.createElement('button');
				delBtn.type = 'button';
				delBtn.className = 'fp-btn-danger';
				delBtn.textContent = 'Suppr.';
				delBtn.addEventListener('click', function () {
					var next = loadPresets();
					next.splice(idx, 1);
					savePresets(next);
					renderBar();
					renderModalList();
					resetEditor();
				});
				btns.appendChild(editBtn);
				btns.appendChild(delBtn);
				item.appendChild(info);
				item.appendChild(btns);
				savedEl.appendChild(item);
			});
		}

		populateDestSelect();
		resetEditor();
		renderBar();


		document.getElementById('fleet-presets-open').addEventListener('click', function () {
			renderModalList();
			modal.hidden = false;
		});
		document.getElementById('fleet-presets-close').addEventListener('click', function () {
			modal.hidden = true;
		});
		modal.addEventListener('click', function (ev) {
			if (ev.target === modal) {
				modal.hidden = true;
			}
		});
		document.getElementById('fp-reset-btn').addEventListener('click', resetEditor);
		document.getElementById('fp-copy-table').addEventListener('click', function () {
			var inputs = shipsGrid.querySelectorAll('input[data-fp-ship]');
			for (var i = 0; i < inputs.length; i++) {
				var sid = inputs[i].getAttribute('data-fp-ship');
				var tableInp = document.getElementById('ship' + sid + '_input');
				inputs[i].value = tableInp ? String(fleetParseAmount(tableInp.value)) : '0';
			}
			updateGroups();
		});

		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			var name = nameEl.value.trim();
			if (!name) {
				return;
			}
			if (!attack && !destSel.value) return fleetError(form, 'Choisissez une destination.');
			var parts = destSel.value.split(':').map(Number);
			var shipMap = {};
			var inputs = shipsGrid.querySelectorAll('input[data-fp-ship]');
			for (var i = 0; i < inputs.length; i++) {
				var qty = parseInt(inputs[i].value, 10) || 0;
				if (qty > 0) {
					shipMap[inputs[i].getAttribute('data-fp-ship')] = qty;
				}
			}
			if (attack && !Object.keys(shipMap).length) return fleetError(form, 'Choisissez au moins un vaisseau.');
			var entry = {
				name: name,
				galaxy: parts[0],
				system: parts[1],
				planet: parts[2],
				type: parts[3],
				mission: parseInt(missionEl.value, 10) || 3,
				speed: setFleetSpeedSlider(speedEl, speedLabelEl),
				ships: shipMap
			};
			if (attack) entry = {name:name, mission:1, speed:entry.speed, ships:shipMap, spy:share.checked};
			var presets = loadPresets();
			var idx = parseInt(editIdxEl.value, 10);
			if (idx >= 0 && idx < presets.length) {
				presets[idx] = entry;
			} else {
				if (presets.length >= MAX_PRESETS) {
					fleetError(form, 'Maximum ' + MAX_PRESETS + ' raccourcis atteints. Éditez ou supprimez-en un existant.');
					return;
				}
				presets.push(entry);
			}
			savePresets(presets);
			renderBar();
			renderModalList();
			resetEditor();
			// Saved: back to the fleet page, the new shortcut is in the bar.
			modal.hidden = true;
		});
	}

	$(function () {
		$('.fleet-ship-qty input[name^="ship"]').on('input', function () {
			fleetSyncRange(this);
		});
		$('.fleet-ship-range').on('input', function () {
			fleetSyncInput(this);
		});
		// Counts leave in digits only, as the slider and the shortcuts read them ("1.000" is a thousand).
		$('.fleet-ships').closest('form').on('submit', function (event) {
			var inputs = this.querySelectorAll('input[name^="ship"]');
			Array.prototype.forEach.call(inputs, function (input) {
				input.value = String(fleetParseAmount(input.value));
			});
			if (!Array.prototype.some.call(inputs, function (input) {
				return Number(input.value) > 0;
			})) {
				event.preventDefault();
				fleetError(this, this.querySelector('.fleet-error').dataset.message);
			}
		});
		initFleetPresets();
	});
})();
