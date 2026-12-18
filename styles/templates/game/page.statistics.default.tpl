{block name="title" prepend}{$LNG.lm_statistics}{/block}
{block name="content"}
<div class="stats-page">
	<div class="stats-title">
		<nav aria-label="{$LNG.lm_statistics|escape}">
			{foreach $Selectors.who as $id => $label}
			<a href="game.php?page=statistics&amp;who={$id}&amp;type={$type}"{if $who == $id} aria-current="page"{/if}>{$label|escape}</a>
			{/foreach}
		</nav>
		{if count($Selectors.range) > 1}
		<form class="stats-filters" name="stats" id="stats" method="get" action="game.php">
			<input type="hidden" name="page" value="statistics">
			<input type="hidden" name="who" value="{$who}">
			<input type="hidden" name="type" value="{$type}">
			<select name="range" id="range" aria-label="{$LNG.st_in_the_positions|escape}" onchange="this.form.submit()">{html_options options=$Selectors.range selected=$range}</select>
		</form>
		{/if}
		<span class="stats-title-date" title="{$LNG.st_updated|escape}">{$stat_date|escape}</span>
	</div>
	<table class="stats-table{if $who == 2} is-alliance{/if}">
		{if $who == 1}
			{include file="shared.statistics.playerTable.tpl"}
		{else}
			{include file="shared.statistics.allianceTable.tpl"}
		{/if}
	</table>
	{if $hasHistory}
	<div id="stats-change" role="tooltip" hidden>
		<span>{$LNG.st_over_day|default:'Over 24 h'|escape}</span>
		<strong></strong>
		<small></small>
	</div>
	{/if}
</div>
{/block}
