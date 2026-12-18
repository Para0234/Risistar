{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page ally-page--narrow">
	<form action="game.php?page=alliance&amp;mode=admin&amp;action=changeName" method="post" class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_name} {$LNG.al_change_title}</h2></header>
		<label class="ally-field"><span class="ally-field-label">{$LNG.al_new_name}</span><input type="text" name="newname" class="ally-input" minlength="3" maxlength="25" required></label>
		<div class="ally-actions ally-actions--end">
			<a class="ally-btn" href="game.php?page=alliance&amp;mode=admin">{$LNG.al_back}</a>
			<button type="submit" class="ally-btn ally-btn--primary">{$LNG.al_change_submit}</button>
		</div>
	</form>
</div>
{/block}
