{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page ally-page--wide">
	{include file="shared.alliance.adminNav.tpl" allyNav="members"}
	<form action="game.php?page=alliance&amp;mode=admin&amp;action=membersSave" method="post" class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$al_users_list}</h2></header>
		<div class="ally-table-wrap">
			<table id="memberList" class="tablesorter ally-table alliance-members-table">
				<thead>
					<tr>
						<th scope="col" class="is-num">{$LNG.al_num}</th>
						<th scope="col">{$LNG.al_member}</th>
						<th scope="col" class="is-center">{$LNG.al_message}</th>
						<th scope="col">{$LNG.al_position}</th>
						<th scope="col" class="is-num">{$LNG.al_points}</th>
						<th scope="col">{$LNG.al_coords}</th>
						<th scope="col">{$LNG.al_member_since}</th>
						<th scope="col">{$LNG.al_estate}</th>
						<th scope="col" class="is-center">{$LNG.al_actions}</th>
					</tr>
				</thead>
				<tbody>
				{foreach $memberList as $userID => $memberListRow}
					<tr>
						<td data-label="{$LNG.al_num}" class="is-num">{$memberListRow@iteration}</td>
						<td data-label="{$LNG.al_member}"><a href="#" class="ally-member-name" onclick="return Dialog.Playercard({$userID}, '{$memberListRow.username|escape:'javascript'|escape:'html'}');">{$memberListRow.username}</a></td>
						<td data-label="{$LNG.al_message}" class="is-center"><a href="#" class="ally-icon-btn" onclick="return Dialog.PM({$userID});" title="{$LNG.write_message}" aria-label="{$LNG.write_message}"><span class="rs-icon rs-icon-message" aria-hidden="true"></span></a></td>
						<td data-label="{$LNG.al_position}">{if $memberListRow.rankID == -1}<span class="ally-rank-founder">{$founder}</span>{elseif !empty($rankSelectList)}{html_options class="rankSelect ally-input ally-input--compact" name="rank[{$userID}]" options=$rankSelectList selected=$memberListRow.rankID}{else}{$rankList[$memberListRow.rankID]}{/if}</td>
						<td data-label="{$LNG.al_points}" class="is-num"><span title="{$memberListRow.points|number}">{shortly_number($memberListRow.points)}</span></td>
						<td data-label="{$LNG.al_coords}"><a href="game.php?page=galaxy&amp;galaxy={$memberListRow.galaxy}&amp;system={$memberListRow.system}">[{$memberListRow.galaxy}:{$memberListRow.system}:{$memberListRow.planet}]</a></td>
						<td data-label="{$LNG.al_member_since}">{$memberListRow.register_time}</td>
						<td data-label="{$LNG.al_estate}">{if $rights.ONLINESTATE}{if $memberListRow.onlinetime < 4}<span class="ally-status ally-status--on">{$LNG.al_memberlist_on}</span>{elseif $memberListRow.onlinetime >= 4 && $memberListRow.onlinetime <= 15}<span class="ally-status ally-status--away">{$memberListRow.onlinetime} {$LNG.al_memberlist_min}</span>{else}<span class="ally-status ally-status--off">{$LNG.al_memberlist_off}</span>{/if}{else}-{/if}</td>
						<td data-label="{$LNG.al_actions}" class="is-center">{if $memberListRow.rankID != -1 && $canKick}<a data-rs-post href="game.php?page=alliance&amp;mode=admin&amp;action=membersKick&amp;id={$userID}" class="ally-icon-btn ally-icon-btn--danger" data-rs-confirm="{$memberListRow.kickQuestion|escape:'html'}" title="{$LNG.al_kick_title|escape:'html'}" aria-label="{$LNG.al_kick_title|escape:'html'}"><span class="rs-icon rs-icon-close" aria-hidden="true"></span></a>{else}-{/if}</td>
					</tr>
				{/foreach}
				</tbody>
			</table>
		</div>
	</form>
</div>
{/block}
{block name="script" append}
<script src="scripts/base/jquery.tablesorter.js?v={$REV}"></script>
<script>$(function() {
	$("#memberList").tablesorter({
		headers: {
			0: { sorter: false },
			3: { sorter: false },
			8: { sorter: false }
		},
		debug: false
	});

	$('.rankSelect').on('change', function () {
		$.post('game.php?page=alliance&mode=admin&action=rank&ajax=1', $(this).serialize(), function (data) {
			NotifyBox(data);
		}, 'json');
	});
});
</script>
{/block}
