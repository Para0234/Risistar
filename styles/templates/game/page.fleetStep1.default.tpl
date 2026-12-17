{block name="title" prepend}{$LNG.lm_fleet}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<form action="game.php?page=fleetStep2" method="post" onsubmit="return CheckTarget()" id="form" class="fstep2-form">
	<input type="hidden" name="token" value="{$token}">
	<input type="hidden" name="fleet_group" value="{$fleetGroup}">
	<input type="hidden" name="target_mission" value="{$mission}">
	<section class="fstep1-shell rs-panel">
		<header class="fstep2-head">
			<div class="fstep2-route">
				<span class="fstep2-target-name">{$LNG.fl_send_fleet}</span>
			</div>
		</header>

		<div class="fstep1-controls">
			<div class="fstep1-row">
				<span class="fstep1-label">{$LNG.fl_destiny}</span>
				<div class="fstep1-coords fleet-coords" data-coord-quick="fleet">
					<input type="text" id="galaxy" name="galaxy" class="coord-part fstep1-num" size="3" maxlength="2" oninput="updateVars()" value="{$galaxy}">
					<input type="text" id="system" name="system" class="coord-part fstep1-num is-sys" size="3" maxlength="3" oninput="updateVars()" value="{$system}">
					<input type="text" id="planet" name="planet" class="coord-part fstep1-num" size="3" maxlength="2" oninput="updateVars()" value="{$planet}">
					<input type="text" class="coord-quick is-hidden" placeholder="{$LNG.coord_quick_placeholder}" autocomplete="off" spellcheck="false" aria-label="{$LNG.coord_quick_title}">
					<button type="button" class="coord-quick-toggle" data-fleet-tip="{$LNG.coord_quick_title|escape}" data-label="{$LNG.coord_quick}" data-label-back="{$LNG.coord_quick_back}">{$LNG.coord_quick}</button>
					<select id="type" name="type" class="fstep1-select" onchange="updateVars()">
						{html_options options=$typeSelect selected=$type}
					</select>
				</div>
			</div>
			<div class="fstep1-row">
				<span class="fstep1-label">{$LNG.fl_fleet_speed}</span>
				<div class="fleet-speed-slider">
					<input type="hidden" name="speed" value="{$speed|default:10}">
					<input type="range" id="speed" class="fleet-speed-range" min="0" max="{count($fleetSpeeds) - 1}" step="1" value="{$speedIndex}" data-speeds="{$fleetSpeeds|json|escape:'html'}" oninput="updateFleetSpeed(this)" aria-label="{$LNG.fl_fleet_speed|escape:'html'}" aria-valuetext="{$speedPct|default:100} %">
					<span id="speed-label" class="fleet-speed-value">{$speedPct|default:100} %</span>
				</div>
			</div>
		</div>

		<div class="fstep1-stats-wrap">
			<div class="fstep1-stats is-top">
				<div class="fstep2-stat"><span class="fstep2-label">Durée</span><strong id="duration">-</strong></div>
				<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_flying_arrival}</span><strong id="arrival">-</strong></div>
				<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_flying_return}</span><strong id="return">-</strong></div>
			</div>
			<div class="fstep1-stats is-bottom">
				<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_distance}</span><strong id="distance">-</strong></div>
				<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_max_speed}</span><strong id="maxspeed">-</strong></div>
				<div class="fstep2-stat"><span class="fstep2-label">Carburant</span><strong id="consumption">-</strong></div>
				<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_cargo_capacity}</span><strong id="storage">-</strong></div>
			</div>
		</div>

		<div class="fstep1-picks">
			<h3 class="fstep2-pane-title">{$colonyTitle|escape}</h3>
			{if !empty($colonyList)}
			<div class="fstep1-pick-grid">
				{foreach $colonyList as $ColonyRow}
				<button type="button" class="fstep1-pick-btn" onclick="setTarget({$ColonyRow.galaxy},{$ColonyRow.system},{$ColonyRow.planet},{$ColonyRow.type});updateVars();">
					<span class="fstep1-pick-name">{$ColonyRow.name}{if $ColonyRow.type == 3} {$LNG.fl_moon_shortcut}{/if}</span>
					<span class="fstep1-pick-coord">[{$ColonyRow.galaxy}:{$ColonyRow.system}:{$ColonyRow.planet}]</span>
				</button>
				{/foreach}
			</div>
			{else}
			<p class="fstep1-empty">{$LNG.fl_no_colony}</p>
			{/if}
		</div>

		{if $ACSList}
		<div class="fstep1-picks">
			<h3 class="fstep2-pane-title">{$LNG.fl_acs_title}</h3>
			<div class="fstep1-pick-grid">
				{foreach $ACSList as $ACSRow}
				<button type="button" class="fstep1-pick-btn is-acs" data-group="{$ACSRow.id}" data-remaining="{$ACSRow.remaining}" data-target="{$ACSRow.galaxy}:{$ACSRow.system}:{$ACSRow.planet}:{$ACSRow.planet_type}" aria-pressed="false" onclick="setACSTarget({$ACSRow.galaxy},{$ACSRow.system},{$ACSRow.planet},{$ACSRow.planet_type},{$ACSRow.id});">
					<span class="fstep1-pick-name">{$ACSRow.name|escape}</span>
					<span class="fstep1-pick-coord">[{$ACSRow.galaxy}:{$ACSRow.system}:{$ACSRow.planet}]</span>
				</button>
				{/foreach}
			</div>
		</div>
		{/if}

		<footer class="fstep2-footer fleet-target-submit">
			<a href="game.php?page=fleetTable" class="fstep2-back">Retour</a>
			<div class="fleet-error" role="alert" data-message="{$LNG.fl_error_same_planet|escape}"></div>
			<button type="submit" class="fstep2-submit">{$LNG.fl_continue}</button>
		</footer>
	</section>
</form>
<script type="text/javascript">
data			= {$fleetdata|json};
shortCutRows	= {$themeSettings.SHORTCUT_ROWS_ON_FLEET1};
fl_no_shortcuts	= '{$LNG.fl_no_shortcuts}';
</script>
{/block}
