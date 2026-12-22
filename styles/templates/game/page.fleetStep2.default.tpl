{block name="title" prepend}{$LNG.lm_fleet}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<form action="game.php?page=fleetStep3" method="post" class="fstep2-form">
<input type="hidden" name="token" value="{$token}">
<section class="fstep2-shell rs-panel">
	<header class="fstep2-head">
		<div class="fstep2-route">
			<span class="fstep2-coord">[{$galaxy}:{$system}:{$planet}]</span>
			<span class="fstep2-arrow" aria-hidden="true">&rarr;</span>
			<span class="fstep2-coord is-dest">[{$targetGalaxy}:{$targetSystem}:{$targetPlanet}]</span>
			<span class="fstep2-target-type">{$LNG["type_planet_{$targetType}"]}</span>
			{if !empty($targetName)}<span class="fstep2-target-name">{$targetName|escape}</span>{/if}
		</div>
	</header>

	{if $attackPreset}
	<details class="fp-review">
		<summary>Composition de la flotte</summary>
		{foreach $backShips as $shipId => $shipAmt}
		<div><span>{$LNG.tech.$shipId|escape}</span><strong>{$shipAmt|number}</strong></div>
		{/foreach}
	</details>
	{/if}
	<div class="fstep2-recap-wrap">
		<div class="fstep2-summary">
			<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_fleet_speed}</span><strong>{$fleetSpeedPct} %</strong></div>
			<div class="fstep2-stat"><span class="fstep2-label">Durée</span><strong>{pretty_fly_time($duration)}</strong></div>
			<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_flying_arrival}</span><strong id="step2-arrival">{$arrivalTime}</strong></div>
			<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_flying_return}</span><strong id="step2-return">{if $mission == 4}&mdash;{else}{$returnTime}{/if}</strong></div>
		</div>
		{if !empty($colonizeInfo)}
		<div class="fstep2-colonize{if $colonizeInfo.atLimit} is-at-limit{/if}">
			<div class="fstep2-col-row">
				<span class="fstep2-col-pos">Position P{$colonizeInfo.position} ({$colonizeInfo.minFields}–{$colonizeInfo.maxFields} cases)</span>
				<span class="fstep2-col-bonuses">
					<span class="fstep2-b{if $colonizeInfo.metalPct > 0} is-pos{elseif $colonizeInfo.metalPct < 0} is-neg{/if}">{$LNG.tech.901} {if $colonizeInfo.metalPct > 0}+{/if}{$colonizeInfo.metalPct} %</span>
					· <span class="fstep2-b{if $colonizeInfo.crystalPct > 0} is-pos{elseif $colonizeInfo.crystalPct < 0} is-neg{/if}">{$LNG.tech.902} {if $colonizeInfo.crystalPct > 0}+{/if}{$colonizeInfo.crystalPct} %</span>
					· <span class="fstep2-b{if $colonizeInfo.deutPct > 0} is-pos{elseif $colonizeInfo.deutPct < 0} is-neg{/if}">{$LNG.tech.903} {if $colonizeInfo.deutPct > 0}+{/if}{$colonizeInfo.deutPct} %</span>
				</span>
			</div>
			<div class="fstep2-col-planets">
				Planètes actuelles : <strong{if $colonizeInfo.atLimit} class="is-limit"{/if}>{$colonizeInfo.current} / {$colonizeInfo.max}</strong>
				{if $colonizeInfo.astro} · {$LNG.tech.124} requise : <strong{if $colonizeInfo.astroMissing} class="is-limit"{/if}>{$colonizeInfo.astro}</strong>{/if}
			</div>
		</div>
		{/if}
	</div>

	<div class="fstep2-body">
		<div class="fstep2-pane fstep2-missions-pane">
			<h3 class="fstep2-pane-title">{$LNG.fl_mission}</h3>
			<div class="fstep2-missions">
			{foreach $MissionSelector as $MissionID}
				<label class="fstep2-mission-opt" for="radio_{$MissionID}">
					<input id="radio_{$MissionID}" type="radio" name="mission" value="{$MissionID}"{if $mission == $MissionID} checked="checked"{/if}>
					<span class="fstep2-mission-dot" aria-hidden="true"></span>
					<span class="fstep2-mission-name">{$LNG["type_mission_{$MissionID}"]}{if $MissionID == 2 && $acs} · {$acs.name|escape}{/if}</span>
				</label>
				{if $MissionID == 15}<div class="fstep2-alert">{$LNG.fl_expedition_alert_message}</div>{/if}
			{/foreach}
			</div>
			{if $StaySelector}
			<div class="fstep2-stay">
				<span class="fstep2-stay-label">{$LNG.fl_hold_time}</span>
				<div class="fstep2-stay-ctrl">{html_options name=staytime options=$StaySelector} <span>{$LNG.fl_hours}</span></div>
			</div>
			{/if}
			{if $lairLeaving}
			<div class="fstep2-lair"><div class="fstep2-lair-warn">{$LNG.fl_lair_leaving}</div></div>
			{/if}
		</div>

		<div class="fstep2-pane fstep2-res-pane">
			<h3 class="fstep2-pane-title">{$LNG.fl_resources}</h3>
			<div class="fstep2-res-rows">
				<div class="fstep2-res-row">
					<span class="fstep2-res-name"><img src="{$dpath}images/901.png?v={$REV}" alt="" width="18" height="18">{$LNG.tech.901}</span>
					<input name="metal" class="fstep2-res-input" type="text" inputmode="numeric" placeholder="0" oninput="calculateTransportCapacity();" onchange="calculateTransportCapacity();">
					<button type="button" class="fstep2-max-btn" onclick="maxResource('metal');">{$LNG.fl_max}</button>
				</div>
				<div class="fstep2-res-row">
					<span class="fstep2-res-name"><img src="{$dpath}images/902.png?v={$REV}" alt="" width="18" height="18">{$LNG.tech.902}</span>
					<input name="crystal" class="fstep2-res-input" type="text" inputmode="numeric" placeholder="0" oninput="calculateTransportCapacity();" onchange="calculateTransportCapacity();">
					<button type="button" class="fstep2-max-btn" onclick="maxResource('crystal');">{$LNG.fl_max}</button>
				</div>
				<div class="fstep2-res-row">
					<span class="fstep2-res-name"><img src="{$dpath}images/903.png?v={$REV}" alt="" width="18" height="18">{$LNG.tech.903}</span>
					<input name="deuterium" class="fstep2-res-input" type="text" inputmode="numeric" placeholder="0" oninput="calculateTransportCapacity();" onchange="calculateTransportCapacity();">
					<button type="button" class="fstep2-max-btn" onclick="maxResource('deuterium');">{$LNG.fl_max}</button>
				</div>
			</div>
			<div class="fstep2-res-actions">
				<button type="button" class="fstep2-res-all" onclick="maxResources();">{$LNG.fl_all_resources}</button>
				<button type="button" class="fstep2-res-clear" id="step2-clear-res">Vider</button>
			</div>
			<div class="fstep2-res-footer">
				<div class="fstep2-metric">
					<span class="fstep2-metric-label">{$LNG.fl_resources_left}</span>
					<strong id="remainingresources">-</strong>
				</div>
				<div class="fstep2-metric is-right">
					<span class="fstep2-metric-label">Carburant</span>
					<strong id="consumption" class="consumption">{$consumption}</strong>
				</div>
			</div>
		</div>
	</div>

	<div class="fleet-error" role="alert"></div>
	<footer class="fstep2-footer">
		<button type="submit" form="fstep2-back-form" class="fstep2-back">Retour</button>
		<button type="submit" class="fstep2-submit fleet-dispatch">Envoyer la flotte</button>
	</footer>
</section>
</form>
<form id="fstep2-back-form" action="game.php?page=fleetStep1" method="post" hidden>
	<input type="hidden" name="galaxy" value="{$targetGalaxy}">
	<input type="hidden" name="system" value="{$targetSystem}">
	<input type="hidden" name="planet" value="{$targetPlanet}">
	<input type="hidden" name="type" value="{$targetType}">
	<input type="hidden" name="fleet_group" value="{$fleetGroup}">
	<input type="hidden" name="target_mission" value="{$mission}">
	<input type="hidden" name="speed" value="{$fleetSpeed|default:10}">
	{foreach $backShips as $shipId => $shipAmt}
	<input type="hidden" name="ship{$shipId}" value="{$shipAmt}">
	{/foreach}
</form>
<script type="text/javascript">
data = {$fleetdata|json};
(function () {
	document.querySelector('.fstep2-form').addEventListener('submit', function (event) {
		var mission = this.querySelector('input[name="mission"]:checked');
		var error = '';
		if (!mission) {
			error = {$LNG.fl_invalid_mission|json};
		} else if (mission.value === '3' && !Array.prototype.some.call(this.querySelectorAll('.fstep2-res-input'), function (input) {
			return fleetResourceAmount(input.name) > 0;
		})) {
			error = {$LNG.fl_no_noresource|json};
		} else if (this.querySelector('.fstep2-res-input') && calculateTransportCapacity() < 0) {
			error = {$LNG.fl_not_enough_space|json};
		}
		if (error) {
			event.preventDefault();
			fleetError(this, error);
		}
	});
	var clearBtn = document.getElementById('step2-clear-res');
	if (clearBtn) {
		clearBtn.addEventListener('click', function () {
			['metal', 'crystal', 'deuterium'].forEach(function (k) {
				var inp = document.getElementsByName(k)[0];
				if (inp) { inp.value = ''; }
			});
			if (typeof calculateTransportCapacity === 'function') { calculateTransportCapacity(); }
		});
	}
	var duration = Number(data && data.duration) || 0;
	if (!duration) { return; }
	var stay = document.querySelector('.fstep2-stay');
	var stayHours = {$StaySelector|json};
	if (stay) stay.addEventListener('change', tickStep2Clock);
	function tickStep2Clock() {
		if (typeof serverTime === 'undefined' || typeof getFormatedDate !== 'function' || typeof tdformat === 'undefined') {
			return;
		}
		var checked = document.querySelector('input[name="mission"]:checked');
		var mission = checked && checked.value;
		var hold = 0;
		if (stay) {
			stay.hidden = mission !== '5' && mission !== '15';
			if (!stay.hidden) hold = Math.round(stayHours[stay.querySelector('select').value] * 3600);
		}
		var now = serverTime.getTime();
		var arrival = now + 1000 * duration;
		{if $acs}
		if (mission === '2') {
			arrival = Math.max(arrival, startTime + {$acs.remaining} * 1000);
		}
		{/if}
		var arr = document.getElementById('step2-arrival');
		var ret = document.getElementById('step2-return');
		if (arr) { arr.textContent = getFormatedDate(arrival, tdformat); }
		if (ret) { ret.textContent = mission === '4' ? '—' : getFormatedDate(arrival + 1000 * (duration + hold), tdformat); }
	}
	Array.prototype.slice.call(document.querySelectorAll('input[name="mission"]')).forEach(function (el) {
		el.addEventListener('change', tickStep2Clock);
	});
	tickStep2Clock();
	window.setInterval(tickStep2Clock, 1000);
})();
</script>
{/block}
