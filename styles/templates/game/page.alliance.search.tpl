{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	<form action="game.php?page=alliance&amp;mode=search" method="post" class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_find_alliances}</h2></header>
		<div class="ally-search">
			<label class="ally-field ally-search-field"><span class="ally-field-label">{$LNG.al_find_text}</span><input type="search" name="searchtext" class="ally-input" value="{$searchText}" autocomplete="off"></label>
			<button type="submit" class="ally-btn ally-btn--primary">{$LNG.al_find_submit}</button>
		</div>
		<div class="ally-actions"><a class="ally-btn ally-btn--small" href="game.php?page=alliance"><span aria-hidden="true">&larr;</span> {$LNG.al_back}</a></div>
	</form>
	{if $searchText !== ''}
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_search_results}</h2></header>
		{if !empty($searchList)}
		<div class="ally-table-wrap">
			<table class="ally-table ally-search-table">
				<thead>
					<tr>
						<th scope="col">{$LNG.al_ally_info_tag}</th>
						<th scope="col">{$LNG.al_ally_info_name}</th>
						<th scope="col" class="is-num">{$LNG.al_ally_info_members}</th>
						<th scope="col" class="is-actions"><span class="ally-sr">{$LNG.al_actions}</span></th>
					</tr>
				</thead>
				<tbody>
					{foreach $searchList as $seachRow}
					<tr>
						<td data-label="{$LNG.al_ally_info_tag}"><a href="game.php?page=alliance&amp;mode=info&amp;id={$seachRow.id}" class="ally-tag">[{$seachRow.tag}]</a></td>
						<td data-label="{$LNG.al_ally_info_name}"><a href="game.php?page=alliance&amp;mode=info&amp;id={$seachRow.id}">{$seachRow.name}</a></td>
						<td data-label="{$LNG.al_ally_info_members}" class="is-num">{$seachRow.members|number}</td>
						<td class="is-actions"><a class="ally-btn ally-btn--primary ally-btn--small" href="game.php?page=alliance&amp;mode=apply&amp;id={$seachRow.id}">{$LNG.al_info_apply}</a></td>
					</tr>
					{/foreach}
				</tbody>
			</table>
		</div>
		{else}
		<p class="ally-empty">{$LNG.al_find_no_alliances}</p>
		{/if}
	</section>
	{/if}
</div>
{/block}
