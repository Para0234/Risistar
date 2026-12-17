{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_alliance}</h2></header>
		<div class="ally-choice-grid">
			<a class="ally-choice" href="game.php?page=alliance&amp;mode=create">
				<span class="ally-choice-icon" aria-hidden="true"><span class="rs-icon rs-icon-buddy"></span></span>
				<span class="ally-choice-title">{$LNG.al_alliance_make}</span>
				<span class="ally-choice-text">{$LNG.al_choice_create_text}</span>
			</a>
			<a class="ally-choice" href="game.php?page=alliance&amp;mode=search">
				<span class="ally-choice-icon" aria-hidden="true"><span class="rs-icon rs-icon-search"></span></span>
				<span class="ally-choice-title">{$LNG.al_alliance_search}</span>
				<span class="ally-choice-text">{$LNG.al_choice_search_text}</span>
			</a>
		</div>
	</section>
</div>
{/block}
