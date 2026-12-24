{include file="overall_header.tpl"}
<div class="lair-cfg">
	{if !$enabled}<div class="errors">{$LNG.lairs_module_off}</div>{/if}
	{if $message}<div class="{if $error}errors{else}notice{/if}">{$message|escape}</div>{/if}

	{if !$template}
	<div class="errors">{$LNG.lairs_no_template}</div>
	{else}

	<div class="card">
		<h2>{$LNG.lairs_season}</h2>
		<span class="live">{$todayInfo|escape}</span>
		<form method="post" action="?page=lairs">
		<input type="hidden" name="token" value="{$adm_token}">
		<input type="hidden" name="action" value="season">
		<table>
		<tr>
			<td class="label"><label for="lair-name">{$LNG.lairs_name}</label></td>
			<td><input type="text" class="wide" id="lair-name" name="name" value="{$name|escape}" maxlength="{$nameLength}" required>
				{if !$owner}<small class="hint warn">{$LNG.lairs_account_missing}</small>{/if}</td>
		</tr>
		<tr>
			<td class="label"><label for="lair-start">{$LNG.lairs_start}</label>{if !$startPinned}<small class="warn">{$LNG.lairs_start_auto}</small>{/if}</td>
			<td><input type="date" id="lair-start" name="start" value="{if $startPinned}{$start}{/if}" placeholder="{$start}"></td>
		</tr>
		<tr>
			<td class="label"><label for="lair-hour">{$LNG.lairs_renewal_hour}</label> <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_renewal_hour_help|escape}">?</span></td>
			<td><input type="number" class="short" id="lair-hour" name="renewal_hour" value="{$renewalHour}" min="0" max="23" step="1" required> h</td>
		</tr>
		<tr>
			<td class="label"><label for="lair-daily">{$LNG.lairs_daily_attacks}</label></td>
			<td><input type="number" class="short" id="lair-daily" name="daily_attacks" value="{$dailyAttacks}" min="0" max="255" step="1" required></td>
		</tr>
		<tr>
			<td class="label"><label for="lair-each">{$LNG.lairs_lair_attacks}</label></td>
			<td><input type="number" class="short" id="lair-each" name="lair_attacks" value="{$lairAttacks}" min="0" max="255" step="1" required></td>
		</tr>
		<tr>
			<td class="label"><label for="lair-move">{$LNG.lairs_move_every}</label></td>
			<td><input type="number" class="short" id="lair-move" name="move_every" value="{$moveEvery}" min="0" max="255" step="1" required></td>
		</tr>
		<tr>
			<td class="label"><label for="lair-radius">{$LNG.lairs_move_radius}</label></td>
			<td><input type="number" class="short" id="lair-radius" name="move_radius" value="{$moveRadius}" min="1" max="255" step="1" required></td>
		</tr>
		</table>
		<div class="actions"><input type="submit" value="{$LNG.lairs_save_season}"{if !$enabled} disabled{/if}></div>
		</form>
	</div>

	<div class="card">
		<h2>{$LNG.lairs_scaling}</h2>
		<form method="post" action="?page=lairs" id="lair-scaling">
		<input type="hidden" name="token" value="{$adm_token}">
		<input type="hidden" name="action" value="scaling">
		<table>
		<tr>
			<td class="label">{$LNG.lairs_scaling_mode}</td>
			<td>
				<label><input type="radio" name="scaling" value="1"{if $scaling} checked{/if}> {$LNG.lairs_scaling_auto}</label><br>
				<label><input type="radio" name="scaling" value="0"{if !$scaling} checked{/if}> {$LNG.lairs_scaling_fixed}</label>
			</td>
		</tr>
		<tr>
			<td class="label"><label for="lair-value">{$LNG.lairs_fixed_value}</label> <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_fixed_value_help|escape}">?</span></td>
			<td><input type="number" id="lair-value" name="value" value="{$value}" min="0" step="1"></td>
		</tr>
		<tr>
			<td class="label"><label for="lair-leaning">{$LNG.lairs_leaning}</label> <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_leaning_help|escape}">?</span></td>
			<td><input type="range" id="lair-leaning-range" min="0" max="1" step="0.01" value="{$leaning}">
				<input type="number" class="short" id="lair-leaning" name="leaning" value="{$leaning}" min="0" max="1" step="0.01"></td>
		</tr>
		<tr>
			<td class="label"><label for="lair-size-min">{$LNG.lairs_size_range}</label> <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_size_range_help|escape}">?</span></td>
			<td>&times;<input type="number" class="short" id="lair-size-min" name="size_min" value="{$spreads.size_min|string_format:"%.2f"}" min="0.1" max="9.99" step="0.01" required>
				&ndash; &times;<input type="number" class="short" name="size_max" value="{$spreads.size_max|string_format:"%.2f"}" min="0.1" max="9.99" step="0.01" required></td>
		</tr>
		<tr>
			<td class="label"><label for="lair-depot-min">{$LNG.lairs_depot_range}</label> <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_depot_range_help|escape}">?</span></td>
			<td>&times;<input type="number" class="short" id="lair-depot-min" name="depot_min" value="{$spreads.depot_min|string_format:"%.2f"}" min="0.1" max="9.99" step="0.01" required>
				&ndash; &times;<input type="number" class="short" name="depot_max" value="{$spreads.depot_max|string_format:"%.2f"}" min="0.1" max="9.99" step="0.01" required></td>
		</tr>
		<tr>
			<td class="label"><label for="lair-mix">{$LNG.lairs_mix_spread}</label> <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_mix_spread_help|escape}">?</span></td>
			<td>&plusmn;<input type="number" class="short" id="lair-mix" name="mix_spread" value="{$spreads.mix_spread|string_format:"%.2f"}" min="0" max="0.9" step="0.01" required></td>
		</tr>
		</table>
		<div class="split">
			<div>
				<strong>{$LNG.lairs_milestones}</strong> <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_milestones_help|escape}">?</span>
				<table id="lair-milestones" data-max="{$maxMilestones}">
				<tr><th>{$LNG.lairs_day}</th><th>{$LNG.lairs_value} <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_value_help|escape}">?</span></th><th>{$LNG.lairs_force} <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_force_help|escape}">?</span></th><th>{$LNG.lairs_bonus} <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_bonus_help|escape}">?</span></th><th></th></tr>
				{foreach $milestones as $n => $point}
				<tr class="milestone">
					<td><input type="number" class="short" name="milestone[{$n}][day]" value="{$point.day}" min="1" max="65535" step="1"></td>
					<td><input type="number" name="milestone[{$n}][value]" value="{$point.value|string_format:"%.0f"}" min="1" step="1"></td>
					<td><input type="number" class="short" name="milestone[{$n}][force]" value="{$point.force}" min="0.01" step="any"></td>
					<td><input type="number" class="short" name="milestone[{$n}][bonus]" value="{$point.bonus}" min="0" max="1000" step="0.01"></td>
					<td><button type="button" class="lair-remove-row">{$LNG.lairs_remove_milestone}</button></td>
				</tr>
				{/foreach}
				<tr class="milestone">
					<td><input type="number" class="short" name="milestone[{$blankRow}][day]" value="" min="1" max="65535" step="1"></td>
					<td><input type="number" name="milestone[{$blankRow}][value]" value="" min="1" step="1"></td>
					<td><input type="number" class="short" name="milestone[{$blankRow}][force]" value="" min="0.01" step="any"></td>
					<td><input type="number" class="short" name="milestone[{$blankRow}][bonus]" value="" min="0" max="1000" step="0.01"></td>
					<td><button type="button" class="lair-remove-row">{$LNG.lairs_remove_milestone}</button></td>
				</tr>
				</table>
				<p><button type="button" id="lair-add-row">{$LNG.lairs_add_milestone}</button></p>
			</div>
			<div>
				<strong>{$LNG.lairs_preview}</strong>
				<table id="lair-preview" data-today="{$today}" data-days="{$projectionDays}">
				<tr><th>{$LNG.lairs_day}</th><th class="num">{$LNG.lairs_value}</th><th class="num">{$LNG.lairs_depot}</th><th class="num">{$LNG.lairs_force}</th><th class="num">{$LNG.lairs_garrison_target}</th><th class="num">{$LNG.lairs_bonus}</th></tr>
				{foreach $projection as $n => $row}
				<tr{if $n == 0} class="today"{/if} data-day="{$row.day}">
					<td>{$row.label|escape}</td>
					<td class="num" data-col="value">{$row.value|number}</td>
					<td class="num" data-col="depot">{$row.depot|number}</td>
					<td class="num" data-col="force">{if $row.force === null}-{else}{$row.force|string_format:"%.2f"}{/if}</td>
					<td class="num" data-col="target">{if $row.target === null}-{else}{$row.target|number}{/if}</td>
					<td class="num" data-col="bonus">{if $row.bonus === null}-{else}{$row.bonus|string_format:"%.1f"}{/if}</td>
				</tr>
				{/foreach}
				</table>
			</div>
		</div>
		<div class="actions"><input type="submit" value="{$LNG.lairs_save_scaling}"{if !$enabled} disabled{/if}></div>
		</form>
	</div>

	<div class="card doctrines">
		<h2>{$LNG.lairs_doctrines}</h2>
		<form method="post" action="?page=lairs">
		<input type="hidden" name="token" value="{$adm_token}">
		<input type="hidden" name="action" value="doctrines">
		<div class="scroll">
		<table>
		<tr>
			<td class="label">{$LNG.lairs_doctrine}</td>
			{foreach $doctrines as $slot => $doctrine}<td><input type="text" name="doctrine_name[{$slot}]" value="{$doctrine.name|escape}" maxlength="32"></td>{/foreach}
		</tr>
		<tr>
			<td class="label">{$LNG.lairs_min_day} <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_min_day_help|escape}">?</span></td>
			{foreach $doctrines as $slot => $doctrine}<td><input type="number" name="doctrine_day[{$slot}]" value="{$doctrine.min_day}" min="1" max="65535" step="1"></td>{/foreach}
		</tr>
		<tr>
			<td class="label">{$LNG.lairs_doctrine_force} <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_doctrine_force_help|escape}">?</span></td>
			{foreach $doctrines as $slot => $doctrine}<td><input type="number" name="doctrine_force[{$slot}]" value="{$doctrine.force|string_format:"%.2f"}" min="0.01" max="100" step="0.01"></td>{/foreach}
		</tr>
		<tr>
			<td class="label">{$LNG.lairs_weight} <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_weight_help|escape}">?</span></td>
			{foreach $doctrines as $slot => $doctrine}<td><input type="number" name="doctrine_weight[{$slot}]" value="{$doctrine.weight}" min="1" max="1000" step="1"></td>{/foreach}
		</tr>
		<tr>
			<td class="label">{$LNG.lairs_active_today}</td>
			{foreach $doctrines as $doctrine}<td>{if $doctrine.name === ''}<span class="muted">-</span>{elseif $doctrine.active}<span class="on">{$LNG.lairs_yes}</span>{else}<span class="off">{$LNG.lairs_no}</span>{/if}</td>{/foreach}
		</tr>
		<tr><th>{$LNG.lairs_ship}</th>{foreach $doctrines as $doctrine}<th>{$LNG.lairs_entered} &rarr; <span title="{$LNG.lairs_today_counts}">{$LNG.lairs_today_short}</span></th>{/foreach}</tr>
		{foreach $ships as $ship}
		<tr>
			<td class="label">{$LNG.tech.{$ship}}</td>
			{foreach $doctrines as $slot => $doctrine}<td><input type="number" name="doctrine[{$slot}][{$ship}]" value="{$doctrine.garrison.$ship|default:0}" min="0" step="1"> <span class="count">{if isset($doctrine.today.$ship)}&rarr; {$doctrine.today.$ship|number}{/if}</span></td>{/foreach}
		</tr>
		{/foreach}
		<tr class="today">
			<td class="label">{$LNG.lairs_garrison_value_today}</td>
			{foreach $doctrines as $doctrine}<td>{if $doctrine.cost > 0}{$doctrine.cost|number}{else}<span class="muted">-</span>{/if}</td>{/foreach}
		</tr>
		<tr class="today">
			<td class="label">{$LNG.lairs_max_raid}</td>
			{foreach $doctrines as $doctrine}<td>{if $doctrine.cost > 0}&times;{$doctrine.maxRaid|string_format:"%.2f"}{else}<span class="muted">-</span>{/if}</td>{/foreach}
		</tr>
		</table>
		</div>
		{if $cargo}<p class="help">{$cargo|escape}</p>{/if}
		<div class="actions"><input type="submit" value="{$LNG.lairs_save_doctrines}"{if !$enabled} disabled{/if}></div>
		</form>
	</div>

	<div class="card">
		<h2>{$LNG.lairs_universe}</h2>
		<form method="post" action="?page=lairs">
		<input type="hidden" name="token" value="{$adm_token}">
		<input type="hidden" name="action" value="targets">
		<table>
		<tr>
			<td class="label"><label for="lair-target">{$LNG.lairs_target}</label> <span class="tooltip lair-tip" data-tooltip-content="{$LNG.lairs_target_help|escape}">?</span><small>{$LNG.lairs_count}: {$count}</small></td>
			<td><input type="number" id="lair-target" name="target" value="{$target}" min="0" max="65535" step="1">
				<input type="submit" value="{$LNG.lairs_save_targets}"{if !$enabled} disabled{/if}></td>
		</tr>
		</table>
		</form>
		<form method="post" action="?page=lairs">
		<input type="hidden" name="token" value="{$adm_token}">
		<input type="hidden" name="action" value="add">
		<table>
		<tr>
			<td class="label">{$LNG.lairs_add}</td>
			<td><input type="number" class="short" name="galaxy" min="1" placeholder="{$LNG.lairs_galaxy}" required>
				<input type="number" class="short" name="system" min="1" placeholder="{$LNG.lairs_system}" required>
				<input type="number" class="short" name="planet" min="1" max="{$positions}" placeholder="{$LNG.lairs_position}" required>
				<input type="submit" value="{$LNG.lairs_add_button}"{if !$enabled} disabled{/if}></td>
		</tr>
		</table>
		</form>
		<table>
		<tr><th>{$LNG.lairs_coords}</th><th>{$LNG.lairs_leaning_resource}</th><th>{$LNG.lairs_doctrine_now}</th><th>{$LNG.lairs_size_now}</th><th>{$LNG.lairs_depot_now}</th><th>{$LNG.lairs_fleets}</th><th></th></tr>
		{foreach $lairs as $lair}
		<tr>
			<td>{$lair.coords}</td>
			<td>{$lair.leaning}</td>
			<td>{$lair.doctrine|escape}</td>
			<td class="num">&times;{$lair.size|string_format:"%.2f"}</td>
			<td class="num">&times;{$lair.stock|string_format:"%.2f"}</td>
			<td>{if $lair.busy}{$LNG.lairs_busy_short}{else}-{/if}</td>
			<td class="num"><form method="post" action="?page=lairs"><input type="hidden" name="token" value="{$adm_token}"><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="{$lair.id}"><input type="submit" value="{$LNG.lairs_remove}"{if !$enabled || $lair.busy} disabled{/if}></form></td>
		</tr>
		{foreachelse}
		<tr><td colspan="7" class="muted">{$LNG.lairs_none}</td></tr>
		{/foreach}
		</table>
	</div>
	{/if}

</div>

<script>{literal}
(function () {
	var form = document.getElementById('lair-scaling');
	if (!form) { return; }
	var rows = document.getElementById('lair-milestones');
	var preview = document.getElementById('lair-preview');
	var range = document.getElementById('lair-leaning-range');
	var leaning = document.getElementById('lair-leaning');
	var fixedValue = document.getElementById('lair-value');

	function num(input) {
		var v = parseFloat(String(input.value).replace(',', '.'));
		return isNaN(v) ? null : v;
	}
	function points() {
		var list = [];
		rows.querySelectorAll('tr.milestone').forEach(function (row) {
			var inputs = row.querySelectorAll('input');
				var day = num(inputs[0]), value = num(inputs[1]), force = num(inputs[2]), bonus = num(inputs[3]);
			if (bonus === null) { bonus = 0; }
			if (day !== null && day >= 1 && value !== null && value > 0 && force !== null && force > 0 && bonus >= 0) {
				list.push([Math.floor(day), value, force, bonus]);
			}
		});
		list.sort(function (a, b) { return a[0] - b[0]; });
		return list.filter(function (p, i) { return i === 0 || p[0] !== list[i - 1][0]; });
	}
	// Same curve as Lairs::interpolate: flat outside the milestones, geometric value, linear force and bonus between them.
	function interpolate(list, day) {
		if (!list.length) { return null; }
		var last = list[list.length - 1];
		if (day <= list[0][0]) { return {value: list[0][1], force: list[0][2], bonus: list[0][3]}; }
		if (day >= last[0]) { return {value: last[1], force: last[2], bonus: last[3]}; }
		for (var n = 1; list[n][0] < day; n++) {}
		var a = list[n - 1], b = list[n], share = (day - a[0]) / (b[0] - a[0]);
		return {value: a[1] * Math.pow(b[1] / a[1], share), force: a[2] + (b[2] - a[2]) * share,
			bonus: a[3] + (b[3] - a[3]) * share};
	}
	function format(n) { return Math.round(n).toLocaleString(); }
	function refresh() {
		var auto = form.querySelector('input[name=scaling]:checked');
		auto = auto && auto.value === '1';
		// Read-only, not disabled: the fixed value is kept when saving in auto mode.
		fixedValue.readOnly = auto;
		var list = points();
		preview.querySelectorAll('tr[data-day]').forEach(function (row) {
			var day = parseInt(row.getAttribute('data-day'), 10);
			var point = auto ? interpolate(list, day) : null;
			var value = point ? Math.round(point.value) : (num(fixedValue) || 0);
			var cells = {};
			row.querySelectorAll('td[data-col]').forEach(function (td) { cells[td.getAttribute('data-col')] = td; });
			cells.value.textContent = format(value);
			cells.depot.textContent = format(1.2 * value);
			cells.force.textContent = point ? point.force.toFixed(2) : '-';
			cells.target.textContent = point ? format(value * point.force) : '-';
			cells.bonus.textContent = point ? point.bonus.toFixed(1) : '-';
		});
	}
	function renumber() {
		rows.querySelectorAll('tr.milestone').forEach(function (row, n) {
			var keys = ['day', 'value', 'force', 'bonus'];
			row.querySelectorAll('input').forEach(function (input, i) { input.name = 'milestone[' + n + '][' + keys[i] + ']'; });
		});
	}
	document.getElementById('lair-add-row').addEventListener('click', function () {
		var all = rows.querySelectorAll('tr.milestone');
		if (all.length >= parseInt(rows.getAttribute('data-max'), 10)) { return; }
		var copy = all[all.length - 1].cloneNode(true);
		copy.querySelectorAll('input').forEach(function (input) { input.value = ''; });
		all[all.length - 1].parentNode.appendChild(copy);
		renumber();
	});
	rows.addEventListener('click', function (event) {
		if (!event.target.classList.contains('lair-remove-row')) { return; }
		var row = event.target.closest('tr.milestone');
		if (rows.querySelectorAll('tr.milestone').length > 1) {
			row.parentNode.removeChild(row);
		} else {
			row.querySelectorAll('input').forEach(function (input) { input.value = ''; });
		}
		renumber();
		refresh();
	});
	range.addEventListener('input', function () { leaning.value = range.value; });
	leaning.addEventListener('input', function () { range.value = leaning.value; });
	form.addEventListener('input', refresh);
	form.addEventListener('change', refresh);
	refresh();
})();
{/literal}</script>
{include file="overall_footer.tpl"}
