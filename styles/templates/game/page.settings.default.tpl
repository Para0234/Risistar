{block name="title" prepend}{$LNG.lm_options}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-settings.css?v={$REV}">
<form action="game.php?page=settings" method="post" class="settings-page">
<input type="hidden" name="mode" value="send">
<div class="settings-tabs">
	<input class="settings-choice" type="radio" name="settingsTab" form="settings-none" id="settings-account" value="account" checked>
	<label for="settings-account" class="settings-tab nav-options">{$LNG.op_tabs.account}</label>
	<div class="settings-list">
		<label class="settings-row"><span>{$LNG.op_username}</span>{if $changeNickTime < 0}<input name="username" size="20" type="text" autocomplete="off">{else}<span>{$username}</span>{/if}</label>
		<label class="settings-row"><span>{$LNG.op_old_pass}</span><input name="password" size="20" type="password" class="autocomplete"></label>
		<label class="settings-row"><span>{$LNG.op_new_pass}</span><input name="newpassword" size="20" maxlength="40" type="password" class="autocomplete"></label>
		<label class="settings-row"><span>{$LNG.op_repeat_new_pass}</span><input name="newpassword2" size="20" maxlength="40" type="password" class="autocomplete"></label>
		<label class="settings-row"><span>{$LNG.op_email_adress} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$LNG.op_email_adress_descrip|escape:'html'}">?</span></span><input name="email" maxlength="64" size="20" value="{$email}" type="text"></label>
		<div class="settings-row"><span>{$LNG.op_permanent_email_adress}</span><span>{$permaEmail}</span></div>
		<label class="settings-row"><span>{$LNG.op_timezone}</span>{html_options name=timezone options=$Selectors.timezones selected=$timezone}</label>
		{if count($Selectors.lang) > 1}
		<label class="settings-row"><span>{$LNG.op_lang}</span>{html_options name=language options=$Selectors.lang selected=$userLang}</label>
		{/if}
		{if isModuleAvailable($smarty.const.MODULE_BANNER)}
		<div class="settings-banner"><img src="userpic.php?id={$userid}" alt="" width="600" height="110" id="userpic"></div>
		{/if}
	</div>

	<input class="settings-choice" type="radio" name="settingsTab" form="settings-none" id="settings-display" value="display">
	<label for="settings-display" class="settings-tab nav-overview">{$LNG.op_tabs.display}</label>
	<div class="settings-list">
		<label class="settings-row"><span>{$LNG.op_build_sub}</span>{html_options name=buildSub options=$Selectors.BuildSub selected=$buildSubStyle}</label>
		<label class="settings-row"><span>{$LNG.op_planet_list} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$LNG.op_planet_list_descrip|escape:'html'}">?</span></span>{html_options name=planetListStyle options=$Selectors.PlanetList selected=$planetListStyle}</label>
		<label class="settings-row"><span>{$LNG.op_sort_planets_by}</span>{html_options name=planetSort options=$Selectors.Sort selected=$planetSort}</label>
		<label class="settings-row"><span>{$LNG.op_sort_kind}</span>{html_options name=planetOrder options=$Selectors.SortUpDown selected=$planetOrder}</label>
		<label class="settings-row"><span>{$LNG.op_fleet_presets} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$LNG.op_fleet_presets_descrip|escape:'html'}">?</span></span><input type="checkbox" id="opt-fleet-presets" checked data-preset-key="{$presetUserKey|escape}"></label>
		<label class="settings-row"><span>{$LNG.op_spy_reports_view}</span>{html_options name=spyReportsView options=$Selectors.SpyView selected=$spyReportsView}</label>
		<label class="settings-row"><span>{$LNG.op_combat_report_classic}</span><input name="combatReportClassic" type="checkbox" value="1" {if $combatReportClassic == 1}checked="checked"{/if}></label>
		<label class="settings-row"><span>{$LNG.op_combat_report_tab}</span><input name="combatReportTab" type="checkbox" value="1" {if $combatReportTab == 1}checked="checked"{/if}></label>
		<label class="settings-row"><span>{$LNG.op_old_simulator}</span><input name="oldSimulator" type="checkbox" value="1" {if $oldSimulator}checked="checked"{/if}></label>
		<label class="settings-row"><span>{$LNG.op_sim_runs} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$LNG.op_sim_runs_descrip|escape:'html'}">?</span></span><input name="simRuns" type="number" min="1" max="10000" required value="{$simRuns}"></label>
		{if count($Selectors.Skins) > 1}
		<label class="settings-row"><span>{$LNG.op_skin_example}</span>{html_options options=$Selectors.Skins selected=$theme name="theme" id="theme"}</label>
		{/if}
	</div>

	<input class="settings-choice" type="radio" name="settingsTab" form="settings-none" id="settings-messages" value="messages">
	<label for="settings-messages" class="settings-tab nav-chat">{$LNG.op_tabs.messages}</label>
	<div class="settings-list">
		<label class="settings-row"><span>{$LNG.op_active_spy_messages_mode}</span><input name="spyMessagesMode" type="checkbox" value="1" {if $spyMessagesMode == 1}checked="checked"{/if}></label>
		<label class="settings-row"><span>{$LNG.op_spy_reports_keep} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$LNG.op_spy_reports_keep_descrip|escape:'html'}">?</span></span>{html_options name=spyReportsKeep options=$Selectors.SpyKeep selected=$spyReportsKeep}</label>
		<label class="settings-row"><span>{$LNG.op_spy_delete_confirm}</span><input name="spyDeleteConfirm" type="checkbox" value="1" {if $spyDeleteConfirm == 1}checked="checked"{/if}></label>
		<label class="settings-row"><span>{$LNG.op_block_pm}</span><input name="blockPM" type="checkbox" value="1" {if $blockPM == 1}checked="checked"{/if}></label>
	</div>

	<input class="settings-choice" type="radio" name="settingsTab" form="settings-none" id="settings-galaxy" value="galaxy">
	<label for="settings-galaxy" class="settings-tab nav-galaxy">{$LNG.op_tabs.galaxy}</label>
	<div class="settings-list">
		<label class="settings-row"><span>{$LNG.op_spy_probes_number} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$LNG.op_spy_probes_number_descrip|escape:'html'}">?</span></span><input name="spycount" size="4" value="{$spycount}" type="text" inputmode="numeric"></label>
		<label class="settings-row"><span>{$LNG.op_max_fleets_messages} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$LNG.op_max_fleets_messages_descrip|escape:'html'}">?</span></span><input name="fleetactions" maxlength="2" size="4" value="{$fleetActions}" type="text" inputmode="numeric"></label>
		<div class="settings-head"><span>{$LNG.op_shortcut}</span></div>
		<label class="settings-row"><span><span class="rs-icon rs-icon-spy" aria-hidden="true"></span> {$LNG.op_spy}</span><input name="galaxySpy" type="checkbox" value="1" {if $galaxySpy == 1}checked="checked"{/if}></label>
		<label class="settings-row"><span><span class="rs-icon rs-icon-message" aria-hidden="true"></span> {$LNG.op_write_message}</span><input name="galaxyMessage" type="checkbox" value="1" {if $galaxyMessage == 1}checked="checked"{/if}></label>
		<label class="settings-row"><span><span class="rs-icon rs-icon-buddy" aria-hidden="true"></span> {$LNG.op_add_to_buddy_list}</span><input name="galaxyBuddyList" type="checkbox" value="1" {if $galaxyBuddyList == 1}checked="checked"{/if}></label>
		<label class="settings-row"><span><span class="rs-icon rs-icon-missile" aria-hidden="true"></span> {$LNG.op_missile_attack}</span><input name="galaxyMissle" type="checkbox" value="1" {if $galaxyMissle == 1}checked="checked"{/if}></label>
	</div>

	<input class="settings-choice" type="radio" name="settingsTab" form="settings-none" id="settings-vacation" value="vacation">
	<label for="settings-vacation" class="settings-tab nav-logout">{$LNG.op_tabs.vacation}</label>
	<div class="settings-list">
		<label class="settings-row"><span>{$LNG.op_activate_vacation_mode} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$LNG.op_activate_vacation_mode_descrip|sprintf:$vacationMin|escape:'html'}">?</span></span><input name="vacation" type="checkbox" value="1" data-confirm="{$LNG.op_vacation_confirm|sprintf:$vacationMin|escape:'html'}" data-confirm-label="{$LNG.op_vacation_confirm_yes|escape:'html'}" data-cancel-label="{$LNG.op_vacation_confirm_no|escape:'html'}"></label>
		<label class="settings-row"><span>{$LNG.op_dlte_account} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$deleteHelp|escape:'html'}">?</span></span><input name="delete" type="checkbox" value="1" {if $delete > 0}checked="checked"{/if}></label>
	</div>

	{if $userAuthlevel > 0}
	<input class="settings-choice" type="radio" name="settingsTab" form="settings-none" id="settings-staff" value="staff">
	<label for="settings-staff" class="settings-tab nav-administration">{$LNG.op_tabs.staff}</label>
	<div class="settings-list">
		<label class="settings-row"><span>{$LNG.op_admin_planets_protection}</span><input name="adminprotection" type="checkbox" value="1" {if $adminProtection > 0}checked="checked"{/if}></label>
	</div>
	{/if}

	<div class="settings-save"><input value="{$LNG.op_save_changes}" type="submit"></div>
</div>
</form>
{/block}
{block name="script" append}
<script>
document.addEventListener('DOMContentLoaded', function () {
	var form = document.querySelector('.settings-page');
	var vacation = form && form.querySelector('input[name="vacation"]');
	if (vacation && window.RisistarDialog) {
		form.addEventListener('submit', function (e) {
			if (!vacation.checked || form.dataset.confirmed) { return; }
			e.preventDefault();
			RisistarDialog.confirm(vacation.dataset.confirm, {
				confirmLabel: vacation.dataset.confirmLabel,
				cancelLabel: vacation.dataset.cancelLabel
			}).then(function (result) {
				if (result.confirmed) { form.dataset.confirmed = '1'; form.submit(); }
			});
		});
	}
	var tabs = document.querySelectorAll('.settings-choice');
	try {
		var last = window.sessionStorage.getItem('settingsTab');
		var open = last && document.getElementById('settings-' + last);
		if (open) { open.checked = true; }
		tabs.forEach(function (tab) {
			tab.addEventListener('change', function () { window.sessionStorage.setItem('settingsTab', tab.value); });
		});
	} catch (e) {}

	var cb = document.getElementById('opt-fleet-presets');
	if (!cb || !window.localStorage) { return; }
	var key = 'risistar_fleet_presets_hidden_' + (cb.getAttribute('data-preset-key') || '');
	try {
		cb.checked = window.localStorage.getItem(key) !== '1';
		cb.addEventListener('change', function () {
			if (cb.checked) { window.localStorage.removeItem(key); }
			else { window.localStorage.setItem(key, '1'); }
		});
	} catch (e) {}
});
</script>
{/block}
