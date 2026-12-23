{block name="title" prepend}{$LNG.lm_buddylist}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<table class="table569 rs-panel rs-buddy">
<tr><th colspan="5" class="rs-buddy-head">{$LNG.bu_buddy_list}{if isModuleAvailable($smarty.const.MODULE_SEARCH)}<a href="#" class="rs-buddy-search-toggle" title="{$LNG.bu_search_title}" aria-label="{$LNG.bu_search_title}" aria-expanded="false" aria-controls="buddySearch"><span class="rs-icon rs-icon-search" aria-hidden="true"></span></a>{/if}</th></tr>
{if isModuleAvailable($smarty.const.MODULE_SEARCH)}
<tr id="buddySearch" class="rs-buddy-search"><td colspan="5">
	<input type="search" id="buddySearchInput" placeholder="{$LNG.sh_player_name}" aria-label="{$LNG.bu_search_title}" autocomplete="off" maxlength="64">
	<div id="buddySearchResults" aria-live="polite"></div>
</td></tr>
{/if}
{if !empty($otherRequestList)}
<tr><th colspan="5" class="rs-buddy-section">{$LNG.bu_requests}</th></tr>
<tr class="rs-buddy-cols">
	<th>{$LNG.bu_player}</th>
	<th>{$LNG.bu_alliance}</th>
	<th>{$LNG.bu_coords}</th>
	<th>{$LNG.bu_text}</th>
	<th class="rs-buddy-actions">{$LNG.bu_action}</th>
</tr>
{foreach $otherRequestList as $otherRequestID => $otherRequestRow}
<tr class="rs-buddy-row">
	<td class="rs-buddy-player"><a href="#" onclick="return Dialog.PM({$otherRequestRow.id});">{$otherRequestRow.username|escape:'html':'UTF-8':false}</a></td>
	<td class="rs-buddy-ally">{if $otherRequestRow.ally_name}<a href="game.php?page=alliance&amp;mode=info&amp;id={$otherRequestRow.ally_id}">{$otherRequestRow.ally_name|escape:'html':'UTF-8':false}</a>{/if}</td>
	<td class="rs-buddy-coords"><a href="game.php?page=galaxy&amp;galaxy={$otherRequestRow.galaxy}&amp;system={$otherRequestRow.system}">[{$otherRequestRow.galaxy}:{$otherRequestRow.system}:{$otherRequestRow.planet}]</a></td>
	<td class="rs-buddy-text">{$otherRequestRow.text|escape:'html':'UTF-8':false}</td>
	<td class="rs-buddy-actions"><a data-rs-post href="game.php?page=buddyList&amp;mode=accept&amp;id={$otherRequestID}" class="rs-buddy-btn is-ok" title="{$LNG.bu_accept}" aria-label="{$LNG.bu_accept}"><span class="rs-icon rs-icon-check" aria-hidden="true"></span></a><a data-rs-post href="game.php?page=buddyList&amp;mode=delete&amp;id={$otherRequestID}" class="rs-buddy-btn is-no" title="{$LNG.bu_decline}" aria-label="{$LNG.bu_decline}"><span class="rs-icon rs-icon-close" aria-hidden="true"></span></a></td>
</tr>
{/foreach}
{/if}
{if !empty($myRequestList)}
<tr><th colspan="5" class="rs-buddy-section">{$LNG.bu_my_requests}</th></tr>
<tr class="rs-buddy-cols">
	<th>{$LNG.bu_player}</th>
	<th>{$LNG.bu_alliance}</th>
	<th>{$LNG.bu_coords}</th>
	<th>{$LNG.bu_text}</th>
	<th class="rs-buddy-actions">{$LNG.bu_action}</th>
</tr>
{foreach $myRequestList as $myRequestID => $myRequestRow}
<tr class="rs-buddy-row">
	<td class="rs-buddy-player"><a href="#" onclick="return Dialog.PM({$myRequestRow.id});">{$myRequestRow.username|escape:'html':'UTF-8':false}</a></td>
	<td class="rs-buddy-ally">{if $myRequestRow.ally_name}<a href="game.php?page=alliance&amp;mode=info&amp;id={$myRequestRow.ally_id}">{$myRequestRow.ally_name|escape:'html':'UTF-8':false}</a>{/if}</td>
	<td class="rs-buddy-coords"><a href="game.php?page=galaxy&amp;galaxy={$myRequestRow.galaxy}&amp;system={$myRequestRow.system}">[{$myRequestRow.galaxy}:{$myRequestRow.system}:{$myRequestRow.planet}]</a></td>
	<td class="rs-buddy-text">{$myRequestRow.text|escape:'html':'UTF-8':false}</td>
	<td class="rs-buddy-actions"><a data-rs-post href="game.php?page=buddyList&amp;mode=delete&amp;id={$myRequestID}" class="rs-buddy-btn is-no" title="{$LNG.bu_cancel_request}" aria-label="{$LNG.bu_cancel_request}"><span class="rs-icon rs-icon-close" aria-hidden="true"></span></a></td>
</tr>
{/foreach}
{/if}
{if !empty($myBuddyList)}
<tr><th colspan="5" class="rs-buddy-section">{$LNG.bu_partners}</th></tr>
<tr class="rs-buddy-cols">
	<th>{$LNG.bu_player}</th>
	<th>{$LNG.bu_alliance}</th>
	<th>{$LNG.bu_coords}</th>
	<th>{$LNG.bu_online}</th>
	<th class="rs-buddy-actions">{$LNG.bu_action}</th>
</tr>
{/if}
{foreach $myBuddyList as $myBuddyID => $myBuddyRow}
<tr class="rs-buddy-row">
	<td class="rs-buddy-player"><a href="#" onclick="return Dialog.PM({$myBuddyRow.id});">{$myBuddyRow.username|escape:'html':'UTF-8':false}</a></td>
	<td class="rs-buddy-ally">{if $myBuddyRow.ally_name}<a href="game.php?page=alliance&amp;mode=info&amp;id={$myBuddyRow.ally_id}">{$myBuddyRow.ally_name|escape:'html':'UTF-8':false}</a>{/if}</td>
	<td class="rs-buddy-coords"><a href="game.php?page=galaxy&amp;galaxy={$myBuddyRow.galaxy}&amp;system={$myBuddyRow.system}">[{$myBuddyRow.galaxy}:{$myBuddyRow.system}:{$myBuddyRow.planet}]</a></td>
	<td class="rs-buddy-status">
	{if $myBuddyRow.onlinetime < 4}
	<span class="rs-buddy-online is-on">{$LNG.bu_connected}</span>
	{elseif $myBuddyRow.onlinetime >= 4 && $myBuddyRow.onlinetime <= 15}
	<span class="rs-buddy-online is-away">{$myBuddyRow.onlinetime} {$LNG.bu_minutes}</span>
	{else}
	<span class="rs-buddy-online is-off">{$LNG.bu_disconnected}</span>
	{/if}
	</td>
	<td class="rs-buddy-actions"><a data-rs-post href="game.php?page=buddyList&amp;mode=delete&amp;id={$myBuddyID}" class="rs-buddy-btn is-no" title="{$LNG.bu_delete}" aria-label="{$LNG.bu_delete}"><span class="rs-icon rs-icon-close" aria-hidden="true"></span></a></td>
</tr>
{/foreach}
</table>
{* No friend yet: the picture stands on the page itself, like the empty spy reports, not inside the panel. *}
{if empty($myBuddyList)}{include file="shared.emptyState.tpl" image="{$dpath}img/buddy-empty.jpg?v={$REV}" label=$LNG.bu_no_buddys}{/if}
{/block}
