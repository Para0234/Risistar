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
		var customBox = document.getElementById('fp-custom-coords');
		var gEl = document.getElementById('fp-g');
		var sEl = document.getElementById('fp-s');
		var pEl = document.getElementById('fp-p');
		var typeEl = document.getElementById('fp-type');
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
			return '[' + p.galaxy + ':' + p.system + ':' + p.planet + ']' + (Number(p.type) === 3 ? ' (L)' : '');
		}

		function populateDestSelect() {
			destSel.innerHTML = '';
			planets.forEach(function (pl) {
				var opt = document.createElement('option');
				opt.value = pl.galaxy + ':' + pl.system + ':' + pl.planet + ':' + pl.type;
				opt.textContent = pl.name + (Number(pl.type) === 3 ? ' (L)' : '') + ' [' + pl.galaxy + ':' + pl.system + ':' + pl.planet + ']';
				destSel.appendChild(opt);
			});
			var customOpt = document.createElement('option');
			customOpt.value = 'custom';
			customOpt.textContent = 'Coordonnées personnalisées…';
			destSel.appendChild(customOpt);
		}

		function syncCustomVisibility() {
			customBox.hidden = destSel.value !== 'custom';
		}

		// Shortcuts mostly automate transport runs: the editor lists the cargo ships only.
		function populateShipsGrid(selectedMap) {
			shipsGrid.innerHTML = '';
			var shown = 0;
			ships.forEach(function (sh) {
				var savedQty = (selectedMap && Number(selectedMap[sh.id]) > 0) ? Number(selectedMap[sh.id]) : 0;
				if (!sh.cargo && savedQty <= 0) {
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
				shipsGrid.appendChild(row);
			});
			if (shown === 0) {
				var none = document.createElement('span');
				none.className = 'fleet-presets-empty';
				none.textContent = 'Aucun vaisseau présent sur cette planète.';
				shipsGrid.appendChild(none);
			}
		}

		function launchPreset(preset) {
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
			nameEl.value = '';
			if (destSel.options.length > 0) {
				destSel.selectedIndex = 0;
			}
			syncCustomVisibility();
			missionEl.value = '3';
			setSpeed(10);
			populateShipsGrid({});
			saveBtn.textContent = 'Enregistrer';
		}

		function loadIntoEditor(index, preset) {
			form.querySelector('.fleet-error').textContent = '';
			editIdxEl.value = String(index);
			nameEl.value = preset.name || '';
			var val = preset.galaxy + ':' + preset.system + ':' + preset.planet + ':' + (preset.type || 1);
			var found = false;
			for (var i = 0; i < destSel.options.length; i++) {
				if (destSel.options[i].value === val) {
					destSel.selectedIndex = i;
					found = true;
					break;
				}
			}
			if (!found) {
				destSel.value = 'custom';
				gEl.value = String(preset.galaxy);
				sEl.value = String(preset.system);
				pEl.value = String(preset.planet);
				typeEl.value = String(preset.type || 1);
			}
			syncCustomVisibility();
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
			if (!presets.length) {
				var p = document.createElement('p');
				p.className = 'fleet-presets-empty';
				p.textContent = 'Aucun raccourci enregistré.';
				savedEl.appendChild(p);
				return;
			}
			presets.forEach(function (pr, idx) {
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

		destSel.addEventListener('change', syncCustomVisibility);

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
		});

		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			var name = nameEl.value.trim();
			if (!name) {
				return;
			}
			var galaxy, system, planet, type;
			if (destSel.value === 'custom') {
				galaxy = parseInt(gEl.value, 10) || 1;
				system = parseInt(sEl.value, 10) || 1;
				planet = parseInt(pEl.value, 10) || 1;
				type = parseInt(typeEl.value, 10) || 1;
			} else {
				var parts = destSel.value.split(':');
				galaxy = parseInt(parts[0], 10) || 1;
				system = parseInt(parts[1], 10) || 1;
				planet = parseInt(parts[2], 10) || 1;
				type = parseInt(parts[3], 10) || 1;
			}
			var shipMap = {};
			var inputs = shipsGrid.querySelectorAll('input[data-fp-ship]');
			for (var i = 0; i < inputs.length; i++) {
				var qty = parseInt(inputs[i].value, 10) || 0;
				if (qty > 0) {
					shipMap[inputs[i].getAttribute('data-fp-ship')] = qty;
				}
			}
			var entry = {
				name: name,
				galaxy: galaxy,
				system: system,
				planet: planet,
				type: type,
				mission: parseInt(missionEl.value, 10) || 3,
				speed: setFleetSpeedSlider(speedEl, speedLabelEl),
				ships: shipMap
			};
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
