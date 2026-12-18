{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page ally-page--narrow">
	<form action="game.php?page=alliance&amp;mode=create&amp;action=send" method="POST" class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_make_alliance}</h2></header>
		<div class="ally-form-stack">
			<label class="ally-field"><span class="ally-field-label">{$LNG.al_make_ally_tag_required}</span><input type="text" name="atag" class="ally-input" size="7" minlength="3" maxlength="7" value="" required autocomplete="off"></label>
			<label class="ally-field"><span class="ally-field-label">{$LNG.al_make_ally_name_required}</span><input type="text" name="aname" class="ally-input" size="20" minlength="3" maxlength="25" value="" required autocomplete="off"></label>
		</div>
		<div class="ally-actions ally-actions--end">
			<a class="ally-btn" href="game.php?page=alliance">{$LNG.al_back}</a>
			<button type="submit" class="ally-btn ally-btn--primary">{$LNG.al_make_submit}</button>
		</div>
	</form>
</div>
{/block}
