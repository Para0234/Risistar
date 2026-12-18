{block name="title" prepend}{$LNG.lm_banned}{/block}
{block name="content"}
{if $staffList}
<table style="width:100%;max-width:760px;">
	<tr>
		<th colspan="3">{$LNG.bn_staff}</th>
	</tr>
	<tr>
		<td>{$LNG.bn_player}</td>
		<td>{$LNG.bn_staff_role}</td>
		<td>{$LNG.bn_staff_contact}</td>
	</tr>
	{foreach $staffList as $staffRow}
	<tr>
		<td>{if $canContact}<a href="#" onclick="return Dialog.Playercard({$staffRow.id});" title="{$LNG.lm_playercard}">{$staffRow.name}</a>{else}{$staffRow.name}{/if}</td>
		<td style="white-space:nowrap">{$staffRow.role}</td>
		<td>{if $canContact && $staffRow.id != $yourId}<a href="#" onclick="return Dialog.PM({$staffRow.id});" title="{$LNG.pl_message}" aria-label="{$LNG.pl_message}"><span class="rs-icon rs-icon-message" aria-hidden="true"></span></a>{else}-{/if}</td>
	</tr>
	{/foreach}
</table>
<br>
{/if}
<table style="width:100%;max-width:760px;">
	<tr>
		<th colspan="5">{$LNG.bn_players_banned_list}</th>
	</tr>
	<tr>
		<td>{$LNG.bn_from}</td>
		<td>{$LNG.bn_until}</td>
		<td>{$LNG.bn_player}</td>
		<td>{$LNG.bn_by}</td>
		<td>{$LNG.bn_reason}</td>
	</tr>
	{if $banCount}
	<tr>
		<td class="right" colspan="5">{$LNG.mg_page}: {if $page != 1}<a href="game.php?page=banList&amp;side={$page - 1}">&laquo;</a>&nbsp;{/if}{for $site=1 to $maxPage}<a href="game.php?page=banList&amp;side={$site}">{if $site == $page}<b>[{$site}]</b>{else}[{$site}]{/if}</a>{if $site != $maxPage}&nbsp;{/if}{/for}{if $page != $maxPage}&nbsp;<a href="game.php?page=banList&amp;side={$page + 1}">&raquo;</a>{/if}</td>
	</tr>
	{foreach $banList as $banRow}
	<tr>
		<td>{$banRow.from}</td>
		<td>{$banRow.to}</td>
		<td>{$banRow.player}</td>
		<td>{if $banRow.adminId && $canContact}<a href="#" onclick="return Dialog.Playercard({$banRow.adminId});" title="{$LNG.lm_playercard}">{$banRow.admin}</a>{else}{$banRow.admin}{/if}</td>
		<td>{$banRow.theme}</td>
	</tr>
	{/foreach}
	<tr>
		<td class="right" colspan="5">{$LNG.mg_page}: {if $page != 1}<a href="game.php?page=banList&amp;side={$page - 1}">&laquo;</a>&nbsp;{/if}{for $site=1 to $maxPage}<a href="game.php?page=banList&amp;side={$site}">{if $site == $page}<b>[{$site}]</b>{else}[{$site}]{/if}</a>{if $site != $maxPage}&nbsp;{/if}{/for}{if $page != $maxPage}&nbsp;<a href="game.php?page=banList&amp;side={$page + 1}">&raquo;</a>{/if}</td>
	</tr>
	<tr>
		<td colspan="5">{$LNG.bn_exists}{$banCount|number}{if $banCount == 1}{$LNG.bn_player_banned|default:$LNG.bn_players_banned}{else}{$LNG.bn_players_banned}{/if}</td>
	</tr>
	{else}
	<tr>
		<td colspan="5">{$LNG.bn_no_players_banned}</td>
	</tr>	
	{/if}
</table>
<br>
<table class="ban-list-art-box">
	<tr>
		<td class="ban-list-art-cell"><img class="ban-list-art" src="{$dpath}img/{if $banCount}goulag-pas-de-chance{else}goulag-cache{/if}.png?v={$REV}" alt="" width="255" height="191"></td>
	</tr>
</table>
{/block}