{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page ally-page--narrow">
	<form action="game.php?page=alliance&amp;mode=admin&amp;action=transfer" method="post" class="rs-panel rs-panel-wide ally-panel ally-danger-zone">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_transfer_alliance}</h2></header>
		{if $transferUserList}
		<label class="ally-field"><span class="ally-field-label">{$LNG.al_transfer_to}</span>{html_options name=newleader options=$transferUserList class="ally-input"}</label>
		<p class="ally-hint">{$LNG.al_transfer_hint}</p>
		{else}
		<p class="ally-empty">{$LNG.al_transfer_nobody}</p>
		{/if}
		<div class="ally-actions ally-actions--end">
			<a class="ally-btn" href="game.php?page=alliance&amp;mode=admin">{$LNG.al_back}</a>
			{if $transferUserList}<button type="submit" class="ally-btn ally-btn--danger">{$LNG.al_transfer_submit}</button>{/if}
		</div>
	</form>
</div>
{/block}
