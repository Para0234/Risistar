{* One list row. Needs $row and $rank. *}
{$medal = $ranking && $rank <= 3}
<div class="hall-row{if $medal} is-top{/if}{if $row.mine} is-mine{/if}"{if $medal} data-rank="{$rank}"{/if}>
	<span class="hall-rank">
		{if $medal}{include file="shared.battleHall.crest.tpl"}{/if}
		<span>{$rank}</span>
	</span>
	<span class="hall-fight">
		<a class="hall-link" href="game.php?page=raport&amp;mode=battlehall&amp;raport={$row.rid}" target="_blank" rel="noopener" aria-label="{$LNG.hall_report|escape}"></a>
		{include file="shared.battleHall.fight.tpl"}
	</span>
	{include file="shared.battleHall.when.tpl"}
	{include file="shared.battleHall.units.tpl"}
</div>
