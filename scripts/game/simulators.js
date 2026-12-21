/*
 * Simulators counted in the browser (Production, Rentabilité, Sondes). The page sends the parameters of the
 * game's rules in #sim-tool-data (ShowBattleSimulatorPage::tools, SimulatorTools); the results follow each input.
 */
(function () {
	'use strict';
	var node = document.getElementById('sim-tool-data'), form = document.querySelector('.sim-calc');
	if (!node || !form) return;
	var data = JSON.parse(node.textContent), labels = data.labels || {}, model = data.production;
	var field = function (name) { return form.querySelector('[name="' + name + '"]'); };
	var value = function (name) { var input = field(name); return input ? Number(input.value) : 0; };
	var show = function (key, text) { var cell = form.querySelector('[data-result="' + key + '"]'); if (cell) cell.textContent = text; };
	var format = function (n) { return number_format(n, 0); };
	var between = function (a, b) { return labels.between.replace('%s', a).replace('%s', b); };
	var each = function (object, callback) { Object.keys(object || {}).forEach(function (key) { callback(key, object[key]); }); };

	// The formulas of the vars, as SimulatorTools::jsFormula wrote them.
	var formulas = null;
	if (model) {
		try {
			formulas = {};
			each(model.formulas, function (id, list) {
				formulas[id] = {};
				each(list, function (res, js) { formulas[id][res] = new Function('v', 'return ' + js + ';'); });
			});
		} catch (e) {
			formulas = null;
		}
	}

	/** The planet as typed: levels of the producers, position, temperature, research and bonuses. */
	function planet() {
		var levels = {}, techs = {};
		each(formulas, function (id) { levels[id] = value(id); });
		each(model.techs, function (res, tech) { techs[res] = value(tech); });
		return {levels: levels, techs: techs, position: value('position'), temp: value('temp'),
			energyTech: value(model.energyTech), resBonus: value('resbonus') / 100, energyBonus: value('energybonus') / 100};
	}

	/** One element's production of a resource, at full production. */
	function yields(id, res, level, p) {
		return formulas[id][res]({BuildLevel: level, BuildLevelFactor: model.full, BuildTemp: p.temp, BuildEnergy: p.energyTech});
	}

	/** As ResourceUpdate::ReBuildCache, basic income included: per hour of each resource, and the energy. */
	function produce(levels, p) {
		var plus = {}, minus = {}, hourly = {}, energyId = model.energy;
		each(model.basic, function (res) { plus[res] = minus[res] = 0; });
		each(formulas, function (id, list) {
			each(list, function (res) {
				var made = yields(id, res, levels[id] || 0, p);
				if (made > 0) plus[res] += made; else minus[res] += made;
			});
		});
		var energy = Math.round(plus[energyId] * model.energySpeed * (1 + p.energyBonus)), used = minus[energyId] * model.energySpeed;
		var level = used === 0 ? 0 : Math.min(1, energy / Math.abs(used)), bonus = model.position[p.position] || {};
		each(model.techs, function (res) {
			var made = used === 0 ? 0 : (plus[res] * (1 + p.resBonus + model.techBonus * (p.techs[res] || 0)) * level * (1 + (bonus[res] || 0)) + minus[res]) * model.resourceSpeed;
			hourly[res] = made + model.basic[res];
		});
		hourly[energyId] = {free: energy + model.basic[energyId] + used, total: energy + model.basic[energyId]};
		return hourly;
	}

	/** Energy of one solar satellite at a temperature. */
	function satellite(temp, p) {
		return yields(data.solar, model.energy, 1, {temp: temp, energyTech: p.energyTech}) * model.energySpeed * (1 + p.energyBonus);
	}

	function production() {
		var p = planet(), hourly = produce(p.levels, p), energyId = model.energy;
		each(hourly, function (res, made) {
			show(res, res == energyId ? format(made.free) + ' / ' + format(made.total) : format(made));
		});
		if (data.solar) {
			// The planet's energy is rounded: the fewest satellites whose rounded energy reaches the one wanted.
			var one = satellite(p.temp, p);
			show('satellites', one > 0 ? format(Math.max(0, Math.ceil((value('wanted') - 0.5) / one))) : '—');
		}
		var body = form.querySelector('[data-table="colonies"] tbody');
		if (!body) return;
		body.textContent = '';
		each(data.colonies, function (position, colony) {
			var row = body.insertRow(), bonus = [];
			if (Number(position) === p.position) row.className = 'selected';
			each(model.position[position], function (res, rate) {
				if (rate > 0) bonus.push('+' + format(rate * 100) + ' % ' + data.names[res]);
			});
			[position, between(format(colony.fields[0]), format(colony.fields[1])), between(colony.temp[0], colony.temp[1]), bonus.join(', '),
				data.solar ? between(format(satellite(colony.temp[0], p)), format(satellite(colony.temp[1], p))) : '—'
			].forEach(function (text) { row.insertCell().textContent = text; });
		});
	}

	/** A payback time: days and hours from one day, else hours and minutes. */
	function duration(hours) {
		var minutes = Math.round(hours * 60), days = Math.floor(minutes / 1440), h = Math.floor(minutes % 1440 / 60), m = minutes % 60;
		return days > 0 ? format(days) + ' ' + labels.day + ' ' + h + ' ' + labels.hour
			: h + ' ' + labels.hour + ' ' + (m < 10 ? '0' : '') + m + ' ' + labels.minute;
	}

	function payback() {
		// The rates are amounts of equal worth: each resource is worth that much metal per unit.
		var rate = function (res) { return value(res) > 0 ? value(901) / value(res) : 0; };
		var p = planet(), worth = function (hourly) {
			var sum = 0;
			each(data.metal, function (res) { sum += (hourly[res] || 0) * rate(res); });
			return sum;
		};
		var now = produce(p.levels, p), base = worth(now), rows = [], energyId = model.energy;
		each(data.prices, function (id, price) {
			var level = p.levels[id] || 0, next = Object.assign({}, p.levels), cost = 0;
			next[id] = level + 1;
			// As BuildFunctions::getElementPrice for the next level of a building.
			var factor = price.factor != 0 && price.factor != 1 ? Math.pow(price.factor, level) : 1;
			each(price.cost, function (res, amount) { cost += amount * factor * rate(res); });
			var after = produce(next, p), energy = after[energyId].free - now[energyId].free;
			// Plants only gain through the mines they power: no gain of their own.
			var gain = energy > 0 ? 0 : worth(after) - base;
			// Energy the level adds (plants) or takes (mines); short when it leaves the planet without enough.
			rows.push({id: id, level: level + 1, cost: cost, gain: gain, hours: gain > 0 ? cost / gain : Infinity,
				energy: energy, short: after[energyId].free < 0 && after[energyId].free < now[energyId].free});
		});
		rows.sort(function (a, b) { return a.hours === b.hours ? 0 : a.hours - b.hours; });
		var body = form.querySelector('[data-table="payback"] tbody');
		body.textContent = '';
		rows.forEach(function (entry) {
			var row = body.insertRow();
			[data.names[entry.id], format(entry.level), format(entry.cost), (entry.energy > 0 ? '+' : '') + format(entry.energy),
				entry.gain > 0 ? format(entry.gain) : '—', isFinite(entry.hours) ? duration(entry.hours) : '—'
			].forEach(function (text) { row.insertCell().textContent = text; });
			if (entry.short) row.cells[3].className = 'lost';
		});
	}

	function probes() {
		var rules = data.probes, gaps = Object.keys(rules.gaps).map(Number);
		var gap = Math.max(value('spyown'), rules.minLevel) - Math.max(value('spytarget'), rules.minLevel);
		gap = Math.min(Math.max(gap, Math.min.apply(null, gaps)), Math.max.apply(null, gaps));
		each(rules.gaps[gap], function (part, needed) {
			var cell = form.querySelector('[data-result="' + part + '"]'), unit = document.createElement('span');
			if (!cell) return;
			if (needed === null) { cell.textContent = labels.hidden; return; }
			cell.textContent = format(needed) + ' ';
			unit.className = 'sub unit';
			unit.textContent = needed > 1 ? labels.probeMany : labels.probeOne;
			cell.appendChild(unit);
		});
	}

	function update() {
		var valid = form.checkValidity() && (data.probes || formulas !== null), note = form.querySelector('[data-invalid]');
		if (note) note.hidden = valid;
		form.querySelectorAll('[data-table]').forEach(function (table) { table.hidden = !valid; });
		if (!valid) {
			form.querySelectorAll('[data-result]').forEach(function (cell) { cell.textContent = '—'; });
			return;
		}
		if (data.probes) probes();
		else if (data.metal) payback();
		else production();
	}

	form.addEventListener('submit', function (event) { event.preventDefault(); });
	form.addEventListener('input', update);
	update();
})();
