{block name="title" prepend}{$LNG.lm_spy_reports}{/block}
{block name="content"}
{include file="shared.attackPresets.tpl"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="spy-cards-page" id="spyCards" data-max-cols="3"><script>{literal}(function(){try{var c=localStorage.getItem("risistar.spyMaxCols");if(/^([1-9]|10)$/.test(c)){document.getElementById("spyCards").dataset.maxCols=c;}}catch(e){}})();{/literal}</script>
	<div class="rs-panel rs-panel-wide spy-cards-bar">
		<div class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.spy_title}</h2><span class="spy-cards-count" id="spyCardsCount">{if $cards}{$LNG.spy_cards_count|sprintf:$countBodies:$countAll}{/if}</span>{if $countNew}<span class="spy-cards-new">{if $countNew == 1}{$LNG.spy_cards_new_one}{else}{$LNG.spy_cards_new_count|sprintf:$countNew}{/if}</span>{/if}</div>
		{if $cards}
		<div class="spy-cards-tools">
			<button type="button" class="spy-tool-toggle spy-sort-toggle{if $sortActive} is-on{/if}" id="spyCardsSortBtn" aria-expanded="false" aria-haspopup="true" aria-controls="spySortMenu" title="{$LNG.spy_filter_sort}" aria-label="{$LNG.spy_filter_sort}"><span class="spy-sort-icon" aria-hidden="true"></span></button>
			<input type="search" class="spy-cards-search" id="spyCardsSearch" placeholder="{$LNG.spy_cards_search}" aria-label="{$LNG.spy_search}" autocomplete="off">
			<span class="sp"></span>
			{if $isOwnIntel}
			<div class="spy-purge">
				<button type="button" class="spy-purge-toggle" id="spyCardsPurgeBtn" aria-haspopup="menu" aria-expanded="false">{$LNG.spy_purge} <span class="spy-history-caret" aria-hidden="true"></span></button>
				<div class="spy-purge-menu" id="spyCardsPurgeMenu" hidden role="menu" aria-label="{$LNG.spy_purge}">
					<button type="button" class="spy-purge-option spy-purge-option-old" role="menuitem" data-purge="deleteOlder" data-confirm="{$LNG.spy_cards_purge_older_confirm|sprintf:$countOlder}" data-confirm-label="{$LNG.spy_purge_old_yes}"{if !$countOlder} disabled{/if}><span class="spy-action-icon" aria-hidden="true"></span><span class="spy-purge-option-lines"><span>{$LNG.spy_cards_purge_older}</span><span>{$LNG.spy_cards_purge_older_hint}</span></span><span class="spy-purge-n">{$countOlder}</span></button>
					<button type="button" class="spy-purge-option spy-purge-option-old" role="menuitem" data-purge="deleteOld" data-confirm="{$LNG.spy_cards_purge_old_confirm|sprintf:$countOld}" data-confirm-label="{$LNG.spy_purge_old_yes}"{if !$countOld} disabled{/if}><span class="spy-action-icon" aria-hidden="true"></span><span>{$LNG.spy_cards_purge_old}</span><span class="spy-purge-n">{$countOld}</span></button>
					<button type="button" class="spy-purge-option spy-purge-option-delete" role="menuitem" data-purge="deleteAll" data-confirm="{$LNG.spy_cards_purge_all_confirm|sprintf:$countAll}" data-confirm-label="{$LNG.spy_delete_all_yes}"><span class="spy-action-icon" aria-hidden="true"></span><span>{$LNG.spy_cards_purge_all}</span><span class="spy-purge-n">{$countAll}</span></button>
				</div>
			</div>
			{/if}
		</div>
		{/if}
	</div>
	<div class="spy-cards" id="spyCardsGrid">
		{foreach $cards as $card}{include file="page.spyReports.card.tpl"}{/foreach}
		<div class="spy-empty-state spy-cards-empty-state" id="spyCardsEmpty"{if $cards} hidden{/if}>
			<div class="spy-empty-transmission">
				<div class="spy-empty-visual">
					<img class="spy-empty-image" src="styles/resource/images/spy-reports-empty.png" alt="">
					<span class="spy-empty-glitch spy-empty-glitch-one" aria-hidden="true"></span>
					<span class="spy-empty-glitch spy-empty-glitch-two" aria-hidden="true"></span>
					<span class="spy-empty-glitch spy-empty-glitch-three" aria-hidden="true"></span>
				</div>
			</div>
			<p class="spy-empty-label">{$LNG.spy_empty}</p>
		</div>
		<div class="spy-cards-more" id="spyCardsMore"{if !$moreCards} hidden{/if}><button type="button" class="spy-cards-more-btn" id="spyCardsMoreBtn">{$LNG.spy_cards_more}</button></div>
		<div class="rs-panel rs-panel-wide spy-cards-empty" id="spyCardsNoMatch" hidden><div class="rs-panel-body"><p class="rs-panel-text">{$LNG.spy_cards_no_match}</p><div class="rs-panel-actions"><button type="button" class="rs-panel-btn" id="spyCardsReset">{$LNG.spy_cards_reset}</button></div></div></div>
	</div>
</div>
<div id="spySortMenu" class="empire-settings-menu spy-settings-menu spy-tool-menu spy-sort-menu spy-cards-popover" hidden>
	<div class="spy-pop-head">
		<span class="spy-pop-title">Affichage &amp; tri</span>
		<button type="button" class="spy-pop-close" data-sortclose aria-label="{$LNG.spy_filter_close}">&times;</button>
	</div>
	<div class="spy-pop-body">
		<form class="spy-pop-form" id="spyCardsSortForm" method="get" action="game.php">
			<input type="hidden" name="page" value="spyReports">
			{if $intelUser}<input type="hidden" name="user" value="{$intelUser}">{/if}
			<div class="spy-pop-section">
				<span class="spy-pop-label">{$LNG.spy_filter_sort}</span>
				<div class="spy-pop-selects">
					<select name="sort" aria-label="{$LNG.spy_filter_sort}">
						<option value="time"{if $filters.sort == 'time'} selected{/if}>{$LNG.spy_sort_time}</option>
						<option value="coords"{if $filters.sort == 'coords'} selected{/if}>{$LNG.spy_sort_coords}</option>
						<option value="resources"{if $filters.sort == 'resources'} selected{/if} title="{$LNG.spy_sort_resources_hint}">{$LNG.spy_sort_resources}</option>
						<option value="fleet"{if $filters.sort == 'fleet'} selected{/if}>{$LNG.spy_cards_fleet}</option>
						<option value="defense"{if $filters.sort == 'defense'} selected{/if}>{$LNG.spy_cards_defense}</option>
					</select>
					<select name="order" aria-label="Ordre">
						<option value="desc"{if $filters.order == 'desc'} selected{/if}>{$LNG.spy_sort_desc}</option>
						<option value="asc"{if $filters.order == 'asc'} selected{/if}>{$LNG.spy_sort_asc}</option>
					</select>
				</div>
			</div>
			<div class="spy-pop-selects spy-cols-row">
				<label class="spy-pop-label" for="spyMaxCols">Colonnes max</label>
				<select id="spyMaxCols">
					{for $cols=1 to 10}
					<option value="{$cols}"{if $cols == 5} selected{/if}>{$cols}</option>
					{/for}
				</select>
			</div>
			<noscript><button type="submit" class="rs-panel-btn">{$LNG.spy_sort_apply}</button></noscript>
		</form>
	</div>
</div>
<div class="spy-history-menu spy-recent-menu" id="spyRecentMenu" hidden role="listbox" aria-label="{$LNG.spy_cards_history}"></div>
<div class="spy-drawer-scrim" id="spyDrawerScrim" hidden></div>
<aside class="rs-panel rs-panel-wide spy-drawer" id="spyDrawer" hidden aria-label="{$LNG.spy_cards_detail}"></aside>
{/block}
{block name="script" append}
<script>
var spyCardsConfig = {
	token: {$spyToken|json},
	user: {$intelUser|json},
	countFormat: {$LNG.spy_cards_count|json},
	bodies: {$countBodies|json},
	reports: {$countAll|json},
	newIds: {$newIds|json},
	deleteBody: {$LNG.spy_cards_delete_body_confirm|json},
	deleteOne: {$LNG.spy_delete_confirm|json},
	deleteOneYes: {$LNG.spy_delete_yes|json},
	deleteManyYes: {$LNG.spy_purge_old_yes|json},
	cancel: {$LNG.spy_delete_cancel|json},
	deleteConfirm: {$spyDeleteConfirm|json},
	dontAsk: {$LNG.spy_delete_dont_ask|json}
};
</script>
<script src="scripts/game/spyCards.js?v={$REV}"></script>
{/block}
