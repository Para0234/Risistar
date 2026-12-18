{block name="content"}
<form action="game.php?page=messages" method="post" class="messages-form">
<input type="hidden" name="mode" value="action">
<input type="hidden" name="ajax" value="1">
<input type="hidden" name="messcat" value="{$MessID}">
<input type="hidden" name="side" value="{$page}">
<input type="hidden" name="kind" value="{$kind}">
<table id="messagestable" class="rs-panel rs-panel-wide messages-list{if $MessID == 999} is-outbox{/if}" data-tab="{$MessID}" data-counts="{$tabCounts|escape:'html'}">
	<tr>
		<th colspan="4">{$LNG.mg_message_title}</th>
	</tr>
	{if !empty($fleetKinds)}
	<tr class="messages-filter-row">
		<td colspan="4">
			<div class="messages-filter">
				<a href="#" class="messages-chip{if $kind == 0} is-active{/if}" onclick="Message.getMessages({$MessID}, 1, 0);return false;"{if $kind == 0} aria-current="true"{/if}>{$LNG.mg_fleet_kind.0}<span class="messages-chip-n">{$fleetTotal}</span></a>
				{foreach $fleetKinds as $fleetKind => $fleetCount}
				<a href="#" class="messages-chip{if $kind == $fleetKind} is-active{/if}{if $fleetCount == 0} is-empty{/if}" onclick="Message.getMessages({$MessID}, 1, {$fleetKind});return false;"{if $kind == $fleetKind} aria-current="true"{/if}>{$LNG.mg_fleet_kind.$fleetKind}<span class="messages-chip-n">{$fleetCount}</span></a>
				{/foreach}
			</div>
		</td>
	</tr>
	{/if}
	{if $MessID == 0 && !empty($spyReportUnread)}
	<tr class="messages-spy-banner">
		<td colspan="4">
			<span>{$spyReportTotal} {if $spyReportTotal > 1}rapports{else}rapport{/if} d'espionnage ({$spyReportUnread} {if $spyReportUnread > 1}non lus{else}non lu{/if}) dans la vue Espionnage.</span>
			<a href="game.php?page=spyReports">Ouvrir les rapports d'espionnage &rarr;</a>
		</td>
	</tr>
	{/if}
	{if empty($MessageList)}
	<tr class="messages-empty">
		<td colspan="4">{$LNG.mg_no_messages}</td>
	</tr>
	{else}
	<tr class="messages-toolbar">
		<td colspan="4">
			<div class="messages-toolbar-inner">
				<select name="actionTop">
				{if $MessID != 999}
				<option value="readmarked">{$LNG.mg_read_marked}</option>
				<option value="readtypeall">{$LNG.mg_read_type_all}</option>
				<option value="readall">{$LNG.mg_read_all}</option>
				{/if}
				<option value="deletemarked">{$LNG.mg_delete_marked}</option>
				<option value="deleteunmarked">{$LNG.mg_delete_unmarked}</option>
				{if $MessID == 999}
				<option value="deletetypeall">{$LNG.mg_clear_outbox}</option>
				{else}
				<option value="deletetypeall">{$LNG.mg_delete_type_all}</option>
				<option value="deleteall">{$LNG.mg_delete_all}</option>
				{/if}
				</select>
				<input value="{$LNG.mg_confirm}" type="submit" name="submitTop">
			</div>
		</td>
	</tr>
	{if $maxPage > 1}
	<tr class="messages-pager">
		<td colspan="4"><span class="messages-pager-label">{$LNG.mg_page}:</span>{if $page != 1}<a href="#" onclick="Message.getMessages({$MessID}, {$page - 1}, {$kind});return false;" aria-label="&laquo;">&laquo;</a>{/if}{for $site=1 to $maxPage}<a href="#" onclick="Message.getMessages({$MessID}, {$site}, {$kind});return false;"{if $site == $page} class="is-current" aria-current="page"{/if}>{$site}</a>{/for}{if $page != $maxPage}<a href="#" onclick="Message.getMessages({$MessID}, {$page + 1}, {$kind});return false;" aria-label="&raquo;">&raquo;</a>{/if}</td>
	</tr>
{/if}
	<tr class="messages-cols">
		<td>{$LNG.mg_action}</td>
		<td>{$LNG.mg_date}</td>
		<td>{if $MessID != 999}{$LNG.mg_from}{else}{$LNG.mg_to}{/if}</td>
		<td>{$LNG.mg_subject}</td>
	</tr>
	{foreach $MessageList as $Message}
	<tr id="message_{$Message.id}" class="message_head{if $MessID != 999 && $Message.unread == 1} mes_unread{/if}">
		<td class="messages-check">
		<input name="messageID[{$Message.id}]" value="1" type="checkbox" aria-label="{$Message.subject|strip_tags}">
		</td>
		<td class="messages-date">{$Message.time}</td>
		<td class="messages-from">{$Message.from}</td>
		<td class="messages-subject"><span class="messages-subject-text">{$Message.subject}</span>
		{if $Message.type == 1 && $MessID != 999}
		<a class="messages-icon-btn messages-reply" href="#" data-subject="{$Message.subject}" onclick="return Dialog.PM({$Message.sender}, Message.CreateAnswer(this.getAttribute('data-subject')));" title="{$LNG.mg_answer_to} {strip_tags($Message.from)}" aria-label="{$LNG.mg_answer_to} {strip_tags($Message.from)}"><span class="rs-icon rs-icon-message" aria-hidden="true"></span></a>
		{/if}
		</td>
	</tr>
	<tr class="messages_body">
		<td class="messages-check-pad"></td>
		<td colspan="3" class="left">
		{$Message.text}
		</td>
	</tr>
	{/foreach}
	{if $maxPage > 1}
	<tr class="messages-pager">
		<td colspan="4"><span class="messages-pager-label">{$LNG.mg_page}:</span>{if $page != 1}<a href="#" onclick="Message.getMessages({$MessID}, {$page - 1}, {$kind});return false;" aria-label="&laquo;">&laquo;</a>{/if}{for $site=1 to $maxPage}<a href="#" onclick="Message.getMessages({$MessID}, {$site}, {$kind});return false;"{if $site == $page} class="is-current" aria-current="page"{/if}>{$site}</a>{/for}{if $page != $maxPage}<a href="#" onclick="Message.getMessages({$MessID}, {$page + 1}, {$kind});return false;" aria-label="&raquo;">&raquo;</a>{/if}</td>
	</tr>
{/if}
	<tr class="messages-toolbar messages-toolbar-bottom">
		<td colspan="4">
			<div class="messages-toolbar-inner">
				<select name="actionBottom">
				{if $MessID != 999}
				<option value="readmarked">{$LNG.mg_read_marked}</option>
				<option value="readtypeall">{$LNG.mg_read_type_all}</option>
				<option value="readall">{$LNG.mg_read_all}</option>
				{/if}
				<option value="deletemarked">{$LNG.mg_delete_marked}</option>
				<option value="deleteunmarked">{$LNG.mg_delete_unmarked}</option>
				{if $MessID == 999}
				<option value="deletetypeall">{$LNG.mg_clear_outbox}</option>
				{else}
				<option value="deletetypeall">{$LNG.mg_delete_type_all}</option>
				<option value="deleteall">{$LNG.mg_delete_all}</option>
				{/if}
				</select>
				<input value="{$LNG.mg_confirm}" type="submit" name="submitBottom">
			</div>
		</td>
	</tr>
	{/if}
</table>
</form>
{/block}
