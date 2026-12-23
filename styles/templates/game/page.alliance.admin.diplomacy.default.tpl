{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	{include file="shared.alliance.adminNav.tpl" allyNav="diplomacy"}

	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_diplo_head}</h2></header>
		<div class="ally-hint">{$LNG.al_diplo_info}</div>
		<div class="ally-diplo-grid">
			{foreach $diploList.0 as $diploMode => $diploAlliances}
			<div class="ally-diplo-card">
				<div class="ally-diplo-card-head">
					<span class="ally-diplo-badge ally-diplo-badge--{$diploMode}">{$LNG.al_diplo_level.$diploMode}</span>
					<a class="ally-btn ally-btn--small" href="game.php?page=alliance&amp;mode=admin&amp;action=diplomacyCreate&amp;diploMode={$diploMode}" onclick="return Dialog.open(this.href, 650, 470);">+ {$LNG.al_diplo_new}</a>
				</div>
				{if $diploAlliances}
				<ul class="ally-diplo-rows">
					{foreach $diploAlliances as $diploID => $diploName}
					<li><span>{$diploName}</span><a data-rs-post href="game.php?page=alliance&amp;mode=admin&amp;action=diplomacyDelete&amp;id={$diploID}" class="ally-icon-btn ally-icon-btn--danger" data-rs-confirm="{$LNG.al_diplo_confirm_delete|escape:'html'}" title="{$LNG.al_diplo_delete|escape:'html'}" aria-label="{$LNG.al_diplo_delete|escape:'html'}"><span class="rs-icon rs-icon-close" aria-hidden="true"></span></a></li>
					{/foreach}
				</ul>
				{else}
				<p class="ally-empty ally-empty--small">{$LNG.al_diplo_no_entry}</p>
				{/if}
			</div>
			{/foreach}
		</div>
	</section>

	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_diplo_accept}</h2></header>
		{if array_filter($diploList.1)}
		<ul class="ally-diplo-rows ally-diplo-rows--list">
			{foreach $diploList.1 as $diploMode => $diploAlliances}{foreach $diploAlliances as $diploID => $diploName}
			<li>
				<span class="ally-diplo-badge ally-diplo-badge--{$diploMode}">{$LNG.al_diplo_level.$diploMode}</span>
				<span class="ally-diplo-name">{$diploName}</span>
				<span class="ally-row-actions">
					<a data-rs-post href="game.php?page=alliance&amp;mode=admin&amp;action=diplomacyAccept&amp;id={$diploID}" class="ally-icon-btn ally-icon-btn--ok" data-rs-confirm="{$LNG.al_diplo_accept_yes_confirm|escape:'html'}" title="{$LNG.al_acept_request|escape:'html'}" aria-label="{$LNG.al_acept_request|escape:'html'}"><span class="rs-icon rs-icon-check" aria-hidden="true"></span></a>
					<a data-rs-post href="game.php?page=alliance&amp;mode=admin&amp;action=diplomacyDelete&amp;id={$diploID}" class="ally-icon-btn ally-icon-btn--danger" data-rs-confirm="{$LNG.al_diplo_accept_no_confirm|escape:'html'}" title="{$LNG.al_decline_request|escape:'html'}" aria-label="{$LNG.al_decline_request|escape:'html'}"><span class="rs-icon rs-icon-close" aria-hidden="true"></span></a>
				</span>
			</li>
			{/foreach}{/foreach}
		</ul>
		{else}
		<p class="ally-empty">{$LNG.al_diplo_no_accept}</p>
		{/if}
	</section>

	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_diplo_accept_send}</h2></header>
		{if array_filter($diploList.2)}
		<ul class="ally-diplo-rows ally-diplo-rows--list">
			{foreach $diploList.2 as $diploMode => $diploAlliances}{foreach $diploAlliances as $diploID => $diploName}
			<li>
				<span class="ally-diplo-badge ally-diplo-badge--{$diploMode}">{$LNG.al_diplo_level.$diploMode}</span>
				<span class="ally-diplo-name">{$diploName}</span>
				<span class="ally-row-actions">
					<a data-rs-post href="game.php?page=alliance&amp;mode=admin&amp;action=diplomacyDelete&amp;id={$diploID}" class="ally-icon-btn ally-icon-btn--danger" data-rs-confirm="{$LNG.al_diplo_confirm_delete|escape:'html'}" title="{$LNG.al_diplo_delete|escape:'html'}" aria-label="{$LNG.al_diplo_delete|escape:'html'}"><span class="rs-icon rs-icon-close" aria-hidden="true"></span></a>
				</span>
			</li>
			{/foreach}{/foreach}
		</ul>
		{else}
		<p class="ally-empty">{$LNG.al_diplo_no_accept}</p>
		{/if}
	</section>
</div>
{/block}
