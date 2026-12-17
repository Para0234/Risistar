{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	{include file="shared.alliance.adminNav.tpl" allyNav="overview"}

	{if $imageRefused}<p class="ally-notice ally-notice--warn" role="alert">{$LNG.al_image_refused_notice}</p>{/if}
	{if $webRefused}<p class="ally-notice ally-notice--warn" role="alert">{$LNG.al_web_refused_notice}</p>{/if}
	{if $saved && !$imageRefused && !$webRefused}<p class="ally-notice ally-notice--ok" role="status">{$LNG.al_saved_notice}</p>{/if}

	<form action="game.php?page=alliance&amp;mode=admin" method="post" class="ally-admin-form">
		<input type="hidden" name="textMode" value="{$textMode}">
		<input type="hidden" name="send" value="1">

		<section class="rs-panel rs-panel-wide ally-panel">
			<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_texts}</h2></header>
			<nav class="ally-subtabs" aria-label="{$LNG.al_texts|escape:'html'}">
				<a class="ally-subtab{if $textMode == 'external'} is-active{/if}" href="game.php?page=alliance&amp;mode=admin&amp;textMode=external"{if $textMode == 'external'} aria-current="page"{/if}>{$LNG.al_outside_text}</a>
				<a class="ally-subtab{if $textMode == 'internal'} is-active{/if}" href="game.php?page=alliance&amp;mode=admin&amp;textMode=internal"{if $textMode == 'internal'} aria-current="page"{/if}>{$LNG.al_inside_text}</a>
				<a class="ally-subtab{if $textMode == 'apply'} is-active{/if}" href="game.php?page=alliance&amp;mode=admin&amp;textMode=apply"{if $textMode == 'apply'} aria-current="page"{/if}>{$LNG.al_request_text}</a>
			</nav>
			<p class="ally-hint">{if $textMode == 'internal'}{$LNG.al_text_hint_internal}{elseif $textMode == 'apply'}{$LNG.al_text_hint_apply}{else}{$LNG.al_text_hint_external}{/if}</p>
			{include file="shared.alliance.bbEditor.tpl" editorId="text" editorValue=$text editorRows=14 editorPreview=true}
			<div class="ally-actions ally-actions--end">
				<button type="reset" class="ally-btn">{$LNG.al_circular_reset}</button>
				<button type="submit" class="ally-btn ally-btn--primary">{$LNG.al_save}</button>
			</div>
		</section>

		<section class="rs-panel rs-panel-wide ally-panel">
			<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_manage_options}</h2></header>
			<div class="ally-form-grid">
				<fieldset class="ally-fieldset">
					<legend>{$LNG.al_options_identity}</legend>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_tag}</span><input type="text" name="ally_tag" class="ally-input" value="{$ally_tag}" size="7" minlength="3" maxlength="7" required></label>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_name}</span><input type="text" name="ally_name" class="ally-input" value="{$ally_name}" size="20" minlength="3" maxlength="25" required></label>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_manage_founder_rank}</span><input type="text" name="owner_range" class="ally-input" value="{$ally_owner_range}" size="30"></label>
				</fieldset>
				<fieldset class="ally-fieldset">
					<legend>{$LNG.al_options_public}</legend>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_home_website}</span><input type="text" inputmode="url" name="web" class="ally-input{if $webRefused} is-invalid{/if}" value="{$ally_web|escape:'html'}" placeholder="https://" size="70" spellcheck="false"></label>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_manage_image}</span><input type="text" inputmode="url" name="image" class="ally-input{if $imageRefused} is-invalid{/if}" value="{$ally_image|escape:'html'}" placeholder="https://i.imgur.com/exemple.png" size="70" spellcheck="false" aria-describedby="ally-image-hosts"></label>
					<p class="ally-hint" id="ally-image-hosts">{$LNG.al_bb_image_rule}<br><span class="ally-hosts">{$bbImageHosts}</span></p>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_view_stats}</span>{html_options name=stats options=$YesNoSelector selected=$ally_stats_data class="ally-input"}</label>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_view_diplo}</span>{html_options name=diplo options=$YesNoSelector selected=$ally_diplo_data class="ally-input"}</label>
				</fieldset>
				<fieldset class="ally-fieldset">
					<legend>{$LNG.al_manage_requests}</legend>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_manage_requests}</span>{html_options name=request_notallow options=$RequestSelector selected=$ally_request_notallow class="ally-input"}</label>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_set_max_members} <span class="ally-muted">({$ally_members|number} {$LNG.al_options_current}{if $ally_max_members_limit}, {$LNG.al_options_max} {$ally_max_members_limit|number}{/if})</span></span><input type="number" min="1"{if $ally_max_members_limit} max="{$ally_max_members_limit}"{/if} name="ally_max_members" class="ally-input" value="{$ally_max_members}" size="8"></label>
					<label class="ally-field"><span class="ally-field-label">{$LNG.al_manage_request_min_points}</span><input type="number" min="0" name="request_min_points" class="ally-input" value="{$ally_request_min_points}" size="30"></label>
				</fieldset>
				<fieldset class="ally-fieldset">
					<legend>{$LNG.al_view_events}</legend>
					<div class="ally-checks">
						{foreach $available_events as $id => $mission}
						<label class="ally-check"><input type="checkbox" name="events[]" value="{$id}"{if in_array($id, $ally_events)} checked{/if}> <span>{$mission}</span></label>
						{/foreach}
					</div>
				</fieldset>
			</div>
			<div class="ally-actions ally-actions--end">
				<button type="reset" class="ally-btn">{$LNG.al_circular_reset}</button>
				<button type="submit" class="ally-btn ally-btn--primary">{$LNG.al_save}</button>
			</div>
		</section>
	</form>

	{if $AllianceOwner}
	<section class="rs-panel rs-panel-wide ally-panel ally-danger-zone">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_sensitive_actions}</h2></header>
		<div class="ally-actions">
			<form action="game.php?page=alliance&amp;mode=admin&amp;action=transfer" method="post"><button type="submit" class="ally-btn">{$LNG.al_transfer_alliance}</button></form>
			<form action="game.php?page=alliance&amp;mode=admin&amp;action=close" method="post" data-rs-confirm="{$LNG.al_close_ally|escape:'html'}"><button type="submit" class="ally-btn ally-btn--danger">{$LNG.al_disolve_alliance}</button></form>
		</div>
	</section>
	{/if}
</div>
{/block}
{block name="script" append}
<script src="scripts/game/bbcodeEditor.js?v={$REV}"></script>
{/block}
