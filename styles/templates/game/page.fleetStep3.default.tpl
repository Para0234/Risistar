{block name="title" prepend}{$LNG.lm_fleet}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<section class="fstep3-shell rs-panel">
	<header class="fstep2-head fstep3-head">
		<div class="fstep2-route">
			<span class="fstep3-ok-badge">&#10003; {$LNG.fl_fleet_sended}</span>
			<span class="fstep3-mission-pill">{$LNG["type_mission_{$targetMission}"]}</span>
		</div>
		<div class="fstep3-route-sub">
			<span class="fstep2-coord">{$from}</span>
			<span class="fstep2-arrow" aria-hidden="true">&rarr;</span>
			<span class="fstep2-coord is-dest">{$destination}</span>
		</div>
	</header>

	<div class="fstep2-recap-wrap">
		<div class="fstep1-stats is-top">
			<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_distance}</span><strong>{$distance|number}</strong></div>
			<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_fleet_speed}</span><strong>{$MaxFleetSpeed|number}</strong></div>
			<div class="fstep2-stat"><span class="fstep2-label">Carburant</span><strong>{$consumption|number}</strong></div>
		</div>
		<div class="fstep3-times">
			<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_arrival_time}</span><strong>{$fleetStartTime}</strong></div>
			<div class="fstep2-stat"><span class="fstep2-label">{$LNG.fl_return_time}</span><strong>{if $targetMission == 4}&mdash;{else}{$fleetEndTime}{/if}</strong></div>
		</div>
	</div>

	<div class="fstep3-fleet">
		<h3 class="fstep2-pane-title">{$LNG.fl_fleet}</h3>
		<div class="fstep3-ship-grid">
			{foreach $FleetList as $ShipID => $ShipCount}
			<div class="fstep3-ship-row">
				<span class="fstep3-ship-name">{$LNG.tech.{$ShipID}}</span>
				<strong class="fstep3-ship-qty">{$ShipCount|number}</strong>
			</div>
			{/foreach}
		</div>
	</div>

	<footer class="fstep2-footer">
		<a href="game.php?page=fleetTable" class="fstep2-back">Retour aux flottes</a>
	</footer>
</section>
<script>
window.addEventListener('load', function () {
	var back = document.querySelector('.fstep3-shell .fstep2-back');
	window.setTimeout(function () {
		window.location.replace(back.href);
	}, 3500);
});
</script>
{/block}
