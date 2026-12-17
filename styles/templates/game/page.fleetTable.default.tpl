{block name="title" prepend}{$LNG.lm_fleet}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="table-scroll fleet-scroll">
<table class="fleet-list rs-panel rs-panel-wide" style="width:100%;max-width:760px;">
	<tr class="fleet-list-summary">
		<th colspan="9">
			<div class="fleet-slots">
				<span>{$LNG.fl_fleets} {$activeFleetSlots} / {$maxFleetSlots}</span>
				<span>{$activeExpedition} / {$maxExpedition} {$LNG.fl_expeditions}</span>
			</div>
		</th>
	</tr>
	<tr class="fleet-list-cols">
		<td>{$LNG.fl_number}</td>
		<td>{$LNG.fl_mission}</td>
		<td>{$LNG.fl_ammount}</td>
		<td>{$LNG.fl_beginning}</td>
		<td>{$LNG.fl_departure}</td>
		<td>{$LNG.fl_destiny}</td>
		<td>{$LNG.fl_arrival}</td>
		<td>{$LNG.fl_objective}</td>
		<td>{$LNG.fl_order}</td>
	</tr>
	{foreach name=FlyingFleets item=FlyingFleetRow from=$FlyingFleetList}
	<tr class="fleet-row">
	<td class="fleet-id">{$smarty.foreach.FlyingFleets.iteration}</td>
	<td class="fleet-mission">{$LNG["type_mission_{$FlyingFleetRow.mission}"]}
	{if $FlyingFleetRow.state == 1}
		<br><a tabindex="0" data-fleet-tip="{$LNG.fl_returning}">{$LNG.fl_r}</a>
	{else}
		<br><a tabindex="0" data-fleet-tip="{$LNG.fl_onway}">{$LNG.fl_a}</a>
	{/if}
	</td>
	<td class="fleet-amount" data-label="{$LNG.fl_ammount}"><a tabindex="0" data-fleet-tip="{foreach $FlyingFleetRow.FleetList as $shipID => $shipCount}{if !$shipCount@first}&#10;{/if}{$LNG.tech.{$shipID}|escape} · {$shipCount|number}{/foreach}">{$FlyingFleetRow.amount}</a></td>
	<td class="fleet-from" data-label="{$LNG.fl_beginning}"><a href="game.php?page=galaxy&amp;galaxy={$FlyingFleetRow.startGalaxy}&amp;system={$FlyingFleetRow.startSystem}">[{$FlyingFleetRow.startGalaxy}:{$FlyingFleetRow.startSystem}:{$FlyingFleetRow.startPlanet}]</a></td>
	<td class="fleet-depart" data-label="{$LNG.fl_departure}"{if $FlyingFleetRow.state == 0} style="color:lime"{/if}>{$FlyingFleetRow.startTime}</td>
	<td class="fleet-to" data-label="{$LNG.fl_destiny}"><a href="game.php?page=galaxy&amp;galaxy={$FlyingFleetRow.endGalaxy}&amp;system={$FlyingFleetRow.endSystem}">[{$FlyingFleetRow.endGalaxy}:{$FlyingFleetRow.endSystem}:{$FlyingFleetRow.endPlanet}]</a></td>
	{if $FlyingFleetRow.mission == 4 && $FlyingFleetRow.state == 0}
	<td class="fleet-arrive" data-label="{$LNG.fl_arrival}">-</td>
	{else}
	<td class="fleet-arrive" data-label="{$LNG.fl_arrival}"{if $FlyingFleetRow.state != 0} style="color:lime"{/if}>{$FlyingFleetRow.endTime}</td>
	{/if}
	<td id="fleettime_{$smarty.foreach.FlyingFleets.iteration}" class="fleets fleet-eta" data-label="{$LNG.fl_objective}" data-fleet-end-time="{$FlyingFleetRow.returntime}" data-fleet-time="{$FlyingFleetRow.resttime}">{pretty_fly_time({$FlyingFleetRow.resttime})}</td>
	<td class="fleet-order" data-label="{$LNG.fl_order}">
	{if !$isVacation && $FlyingFleetRow.state != 1}
		<form action="game.php?page=fleetTable&amp;action=sendfleetback" method="post">
		<input name="fleetID" value="{$FlyingFleetRow.id}" type="hidden">
		<input value="{$LNG.fl_send_back}" type="submit">
		</form>
		{if $FlyingFleetRow.mission == 1}
		<form action="game.php?page=fleetTable&amp;action=acs#fleet-group" method="post">
		<input name="fleetID" value="{$FlyingFleetRow.id}" type="hidden">
		<input value="{$LNG.fl_acs}" type="submit">
		</form>
		{/if}
	{else}
	&nbsp;-&nbsp;
	{/if}
	</td>
	</tr>
	{foreachelse}
	<tr class="fleet-empty">
		<td colspan="9">-</td>
	</tr>
	{/foreach}
	{if $maxFleetSlots == $activeFleetSlots}
	<tr><td colspan="9">{$LNG.fl_no_more_slots}</td></tr>
	{/if}
</table>
</div>
{if !empty($acsData)}
{include file="shared.fleetTable.acsTable.tpl"}
{/if}
<form action="?page=fleetStep1" method="post">
<input type="hidden" name="galaxy" value="{$targetGalaxy}">
<input type="hidden" name="system" value="{$targetSystem}">
<input type="hidden" name="planet" value="{$targetPlanet}">
<input type="hidden" name="type" value="{$targetType}">
<input type="hidden" name="target_mission" value="{$targetMission}">
<table class="table519 fleet-ships rs-panel">
	<tr class="fleet-ships-title">
		<th colspan="4">{$LNG.fl_new_mission_title}</th>
	</tr>
	<tr class="fleet-ships-cols" style="height:20px;">
		<td>{$LNG.fl_ship_type}</td>
		<td>{$LNG.fl_ship_available}</td>
		<td>-</td>
		<td>-</td>
	</tr>
	{foreach $FleetsOnPlanet as $FleetRow}
	<tr class="fleet-ship">
		<td class="fleet-ship-name">{if $FleetRow.speed != 0} <a tabindex="0" data-fleet-tip="{$LNG.fl_speed_title} {$FleetRow.speed}">{$LNG.tech.{$FleetRow.id}}</a>{else}{$LNG.tech.{$FleetRow.id}}{/if}</td>
		<td class="fleet-ship-count" id="ship{$FleetRow.id}_value">{$FleetRow.count|number}</td>
		{if $FleetRow.speed != 0}
		<td class="fleet-ship-max"><a href="javascript:maxShip('ship{$FleetRow.id}');">{$LNG.fl_max}</a></td>
		<td class="fleet-ship-qty"><span class="fleet-ship-qty-row"><input name="ship{$FleetRow.id}" id="ship{$FleetRow.id}_input" size="7" value="0" inputmode="numeric" autocomplete="off"><label class="fleet-ship-slider"><input type="range" class="fleet-ship-range" min="0" max="{$FleetRow.count}" step="1" value="0" style="--factor: 0%" aria-label="{$LNG.tech.{$FleetRow.id}|escape:'html'}"></label></span></td>
		{else}
		<td class="fleet-ship-max">&nbsp;</td>
		<td class="fleet-ship-qty">&nbsp;</td>
		{/if}
	</tr>
	{/foreach}
	<tr class="fleet-ships-actions" style="height:20px;">
	{if count($FleetsOnPlanet) == 0}
	<td colspan="4">{$LNG.fl_no_ships}</td>
	{else}
	<td colspan="2"><a href="javascript:noShips();">{$LNG.fl_remove_all_ships}</a></td>
	<td colspan="2"><a href="javascript:maxShips();">{$LNG.fl_select_all_ships}</a></td>
	{/if}
	</tr>
	{if $maxFleetSlots != $activeFleetSlots}
	<tr class="fleet-ships-go">
		<td colspan="4">
			<div class="fleet-ships-submit">
				<div class="fleet-error" role="alert" data-message="Sélectionnez au moins un vaisseau."></div>
				<button type="submit" class="fstep2-submit">{$LNG.fl_continue}</button>
			</div>
		</td>
	</tr>
	{/if}
</table>
</form>
<br>
<div class="fleet-presets rs-panel" id="fleet-presets-box" data-user-key="{$presetUserKey|escape}" hidden>
	<div class="fleet-presets-head">
		<span class="fleet-presets-title">Raccourcis</span>
		<button type="button" class="fleet-presets-manage" id="fleet-presets-open">Éditer</button>
	</div>
	<div class="fleet-error" role="alert"></div>
	<div class="fleet-presets-list" id="fleet-presets-list"></div>
	<form action="game.php?page=fleetStep2" method="post" id="fleet-preset-launch-form" hidden>
		<input type="hidden" name="quick_preset" value="1">
		<input type="hidden" name="galaxy" value="">
		<input type="hidden" name="system" value="">
		<input type="hidden" name="planet" value="">
		<input type="hidden" name="type" value="1">
		<input type="hidden" name="speed" value="10">
		<input type="hidden" name="target_mission" value="3">
		<div id="fleet-preset-launch-ships"></div>
	</form>
</div>
<div class="fleet-presets-modal" id="fleet-presets-modal" hidden role="dialog" aria-modal="true" aria-labelledby="fleet-presets-modal-title">
	<div class="fleet-presets-dialog">
		<div class="fleet-presets-dialog-head">
			<h3 id="fleet-presets-modal-title">Raccourcis</h3>
			<button type="button" class="fleet-presets-close" id="fleet-presets-close" aria-label="Fermer">&times;</button>
		</div>
		<div class="fleet-presets-saved" id="fleet-presets-saved"></div>
		<form class="fleet-presets-editor" id="fleet-preset-form">
			<input type="hidden" id="fp-edit-index" value="-1">
			<div class="fp-grid">
				<label class="fp-field"><span>Nom</span><input type="text" id="fp-name" maxlength="28" placeholder="Ex. Rapatriement" required></label>
				<label class="fp-field"><span>Destination</span><select id="fp-dest-select"></select></label>
				<div class="fp-field fp-coords" id="fp-custom-coords" hidden>
					<span>Coordonnées</span>
					<div class="fp-coord-inputs">
						<input type="number" id="fp-g" min="1" max="9" value="{$targetGalaxy}" placeholder="G">
						<input type="number" id="fp-s" min="1" max="499" value="{$targetSystem}" placeholder="S">
						<input type="number" id="fp-p" min="1" max="15" value="{$targetPlanet}" placeholder="P">
						<select id="fp-type">
							<option value="1">Planète</option>
							<option value="3">Lune</option>
						</select>
					</div>
				</div>
				<label class="fp-field"><span>Mission</span>
					<select id="fp-mission">
						<option value="3">Transporter</option>
						<option value="4">Déployer</option>
					</select>
				</label>
				<div class="fp-field"><span>Vitesse</span>
					<div class="fleet-speed-slider fp-speed-slider">
						<input type="range" id="fp-speed" class="fleet-speed-range" min="0" max="{count($fleetSpeeds) - 1}" step="1" value="{count($fleetSpeeds) - 1}" data-speeds="{$fleetSpeeds|json|escape:'html'}" aria-label="Vitesse" aria-valuetext="100 %">
						<span id="fp-speed-label" class="fleet-speed-value">100 %</span>
					</div>
				</div>
			</div>
			<div class="fp-ships-head">
				<span>Tout à zéro = sélection en cours</span>
				<button type="button" class="fp-btn-ghost" id="fp-copy-table">Copier la sélection</button>
			</div>
			<div class="fp-ships-grid" id="fp-ships-grid"></div>
			<div class="fleet-error" role="alert"></div>
			<div class="fp-actions">
				<button type="submit" class="fp-btn-primary" id="fp-save-btn">Enregistrer</button>
				<button type="button" class="fp-btn-ghost" id="fp-reset-btn">Nouveau</button>
			</div>
		</form>
	</div>
</div>
<script type="application/json" id="fleet-presets-bootstrap">{$presetPlanets|json_encode nofilter}</script>
<script type="application/json" id="fleet-presets-ships">{$presetShips|json_encode nofilter}</script>
<br>
<table class="table519 fleet-bonus rs-panel">
	<tr><th colspan="3">{$LNG.fl_bonus}</th></tr>
	<tr><th style="width:33%">{$LNG.fl_bonus_attack}</th><th style="width:33%">{$LNG.fl_bonus_defensive}</th><th style="width:33%">{$LNG.fl_bonus_shield}</th></tr>
	<tr><td>+{$bonusAttack} %</td><td>+{$bonusDefensive} %</td><td>+{$bonusShield} %</td></tr>
	<tr><th style="width:33%">{$LNG.tech.115}</th><th style="width:33%">{$LNG.tech.117}</th><th style="width:33%">{$LNG.tech.118}</th></tr>
	<tr><td>+{$bonusCombustion} %</td><td>+{$bonusImpulse} %</td><td>+{$bonusHyperspace} %</td></tr>
</table>
{/block}
{block name="script" append}<script src="scripts/game/fleetTable.js?v={$REV}"></script>{/block}