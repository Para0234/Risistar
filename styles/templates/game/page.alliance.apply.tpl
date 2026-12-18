{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	<form action="game.php?page=alliance&amp;mode=apply&amp;id={$allyid}" method="post" class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$al_write_request}</h2></header>
		<label class="ally-field-label" for="message">{$LNG.al_message}</label>
		{include file="shared.alliance.bbEditor.tpl" editorId="message" editorValue=$applytext editorRows=14 editorPreview=true}
		<div class="ally-actions ally-actions--end">
			<a class="ally-btn" href="game.php?page=alliance&amp;mode=search">{$LNG.al_back}</a>
			<button type="submit" class="ally-btn ally-btn--primary">{$LNG.al_applyform_send}</button>
		</div>
	</form>
</div>
{/block}
{block name="script" append}
<script src="scripts/game/bbcodeEditor.js?v={$REV}"></script>
{/block}
