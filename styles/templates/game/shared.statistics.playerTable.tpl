<tr class="stats-cols">
	<th class="stats-rank">{$LNG.st_position}</th>
	<th class="stats-name">{$LNG.st_player}</th>
	<th class="stats-pm">&nbsp;</th>
	<th class="stats-ally">{$LNG.st_alliance}</th>
	<th class="stats-points">{$LNG.st_points}</th>
</tr>
{if $draw && !$draw.after}{include file="shared.statistics.draw.tpl"}{/if}
{foreach name=RangeList item=RangeInfo from=$RangeList}
<tr data-rank="{$RangeInfo.rank}" class="stats-row{if $RangeInfo.id == $CUser_id} is-self{/if}">
	{include file="shared.statistics.rank.tpl" inline}
	<td class="stats-name"><a href="#" onclick="return Dialog.Playercard({$RangeInfo.id});"{if !empty($RangeInfo.banned)} class="is-banned"{/if}{if $RangeInfo.id == $CUser_id} style="color:lime"{/if}>{$RangeInfo.name|escape}</a></td>
	<td class="stats-pm">{if $RangeInfo.id != $CUser_id}<a href="#" onclick="return Dialog.PM({$RangeInfo.id});" title="{$LNG.st_write_message}" aria-label="{$LNG.st_write_message}"><span class="rs-icon rs-icon-message" aria-hidden="true"></span></a>{/if}</td>
	<td class="stats-ally{if !$RangeInfo.allyid || $RangeInfo.tag == ''} is-empty{/if}">{if $RangeInfo.allyid && $RangeInfo.tag != ''}<a href="game.php?page=alliance&amp;mode=info&amp;id={$RangeInfo.allyid}"{if $RangeInfo.allyid == $CUser_ally} class="stats-own-tag"{/if}>[{$RangeInfo.tag|escape}]</a>{else}–{/if}</td>
	<td class="stats-points">{if isset($RangeInfo.change)}<button type="button" class="stats-score" aria-expanded="false" aria-controls="stats-change"
		data-direction="{$RangeInfo.change.direction}" data-points="{$RangeInfo.change.points|escape}" data-detail="{$RangeInfo.change.detail|escape}">{$RangeInfo.points}</button>{else}{$RangeInfo.points}{/if}</td>
</tr>
{if $draw && $draw.after == $smarty.foreach.RangeList.iteration}
	{include file="shared.statistics.draw.tpl"}
{/if}
{/foreach}
