<section class="rs-panel fleet-group" id="fleet-group">
	<header class="fstep2-head">
		<strong class="fstep2-pane-title">{$LNG.fl_sac_of_fleet}</strong>
		<span>{$LNG.fl_flying_arrival} · {$acsData.arrival}</span>
	</header>
	<div class="fleet-group-body">
		<div class="fleet-group-line">
			<strong id="acsName">{$acsData.acsName|escape}</strong>
			<button type="button" class="fstep2-back" id="acs-rename">{$LNG.fl_acs_change}</button>
		</div>
		<div class="fleet-group-members">
			<span class="fstep2-label">{$LNG.fl_members_invited}</span>
			{foreach $acsData.invitedUsers as $member}<span>{$member|escape}</span>{/foreach}
		</div>
		<form class="fleet-group-line" action="game.php?page=fleetTable&amp;action=acs#fleet-group" method="post">
			<input name="fleetID" value="{$acsData.mainFleetID}" type="hidden">
			<input name="username" type="text" placeholder="{$LNG.fl_invite_members|escape}" aria-label="{$LNG.fl_invite_members|escape}" required autocomplete="off">
			<button type="submit" class="fstep2-submit">{$LNG.fl_invite|default:$LNG.fl_continue}</button>
		</form>
		{if !empty($acsData.statusMessage)}
		<div role="status" class="{if $acsData.invited}fleet-group-ok{else}fleet-error{/if}">{$acsData.statusMessage|escape}</div>
		{/if}
	</div>
</section>
<script>
document.getElementById('acs-rename').addEventListener('click', function () {
	var label = document.getElementById('acsName');
	RisistarDialog.prompt({$LNG.fl_acs_change_name|json}, label.textContent).then(function (name) {
		if (name === null) return;
		$.post('game.php?page=fleetTable&action=acs', {
			fleetID: {$acsData.mainFleetID}, acsName: name.trim()
		}, function (error) {
			if (error !== false) {
				RisistarDialog.alert(error);
				return;
			}
			label.textContent = name.trim();
		}, 'json').fail(function () {
			RisistarDialog.alert({$LNG.fl_invalid_mission|json});
		});
	});
});
</script>
