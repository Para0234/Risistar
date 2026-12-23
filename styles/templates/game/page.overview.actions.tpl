{block name="title" prepend}{$LNG.lm_overview}{/block}
{block name="dialog_title"}<span class="dialog-chrome-tabs" role="tablist"><button type="button" class="dialog-chrome-tab is-active" role="tab" aria-selected="true" data-panel="ov-rename-panel">{$LNG.ov_planet_rename}</button><button type="button" class="dialog-chrome-tab" role="tab" aria-selected="false" data-panel="ov-abandon-panel">{$LNG.ov_delete_planet}</button></span>{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<form id="ov-rename-panel" class="ov-action" role="tabpanel" onsubmit="checkrename(); return false;">
	<div class="ov-action-row"><button type="button" class="ov-dice" onclick="randomName()" title="{$LNG.ov_random_name}" aria-label="{$LNG.ov_random_name}"><svg viewBox="0 0 24 24" width="21" height="21" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="3.5" fill="none" stroke="currentColor" stroke-width="1.6"/><g fill="currentColor"><circle cx="8.5" cy="8.5" r="1.4"/><circle cx="15.5" cy="8.5" r="1.4"/><circle cx="8.5" cy="12" r="1.4" visibility="hidden"/><circle cx="12" cy="12" r="1.4"/><circle cx="15.5" cy="12" r="1.4" visibility="hidden"/><circle cx="8.5" cy="15.5" r="1.4"/><circle cx="15.5" cy="15.5" r="1.4"/></g></svg></button><input type="text" name="name" id="name" maxlength="20" autocomplete="off" placeholder="{$LNG.ov_rename_label}" aria-label="{$LNG.ov_rename_label}"><input type="submit" value="{$LNG.ov_planet_rename}"></div>
</form>
<form id="ov-abandon-panel" class="ov-action" role="tabpanel" onsubmit="checkcancel(); return false;" hidden>
	<p>{$ov_security_confirm}</p>
	<div class="ov-action-row"><input type="password" name="password" id="password" maxlength="20" autocomplete="off" placeholder="{$LNG.ov_password}" aria-label="{$LNG.ov_password}"><input type="submit" value="{$LNG.ov_delete_planet}"></div>
</form>
{/block}
{block name="script" append}
    <script src="scripts/game/overview.actions.js?v={$REV}-post"></script>
{/block}