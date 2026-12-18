{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page ally-page--narrow">
	<form action="game.php?page=alliance&amp;mode=cancelApply" method="post" class="rs-panel rs-panel-wide ally-panel" data-rs-confirm="{$cancel_request_confirm|escape:'html'}">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_your_request_title}</h2></header>
		<p class="ally-lead"><span class="ally-pending-dot" aria-hidden="true"></span>{$request_text}</p>
		<div class="ally-actions">
			<button type="submit" class="ally-btn ally-btn--danger">{$LNG.al_cancel_request}</button>
		</div>
	</form>
</div>
{/block}
