{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page ally-page--wide">
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head ally-head-row">
			<h2 class="rs-panel-title">{$al_users_list}</h2>
			<a class="ally-btn ally-btn--small" href="game.php?page=alliance"><span aria-hidden="true">&larr;</span> {$LNG.al_back}</a>
		</header>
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
					</tr>
				</thead>
				<tbody>
				{foreach $memberList as $userID => $memberListRow}
					<tr>
						<td data-label="{$LNG.al_num}" class="is-num">{$memberListRow@iteration}</td>
						<td data-label="{$LNG.al_member}"><a href="#" class="ally-member-name" onclick="return Dialog.Playercard({$userID}, '{$memberListRow.username|escape:'javascript'|escape:'html'}');">{$memberListRow.username}</a></td>
						<td data-label="{$LNG.al_message}" class="is-center"><a href="#" class="ally-icon-btn" onclick="return Dialog.PM({$userID});" title="{$LNG.write_message}" aria-label="{$LNG.write_message}"><span class="rs-icon rs-icon-message" aria-hidden="true"></span></a></td>
						<td data-label="{$LNG.al_position}">{$memberListRow.rankName}</td>
						<td data-label="{$LNG.al_points}" class="is-num" data-points="{$memberListRow.points}">{$memberListRow.points|number}</td>
						<td data-label="{$LNG.al_coords}"><a href="game.php?page=galaxy&amp;galaxy={$memberListRow.galaxy}&amp;system={$memberListRow.system}" data-postion="{$memberListRow.galaxy}:{$memberListRow.system}:{$memberListRow.planet}">[{$memberListRow.galaxy}:{$memberListRow.system}:{$memberListRow.planet}]</a></td>
						<td data-label="{$LNG.al_member_since}">{$memberListRow.register_time}</td>
						<td data-label="{$LNG.al_estate}">{if $rights.ONLINESTATE}{if $memberListRow.onlinetime < 4}<span class="ally-status ally-status--on">{$LNG.al_memberlist_on}</span>{elseif $memberListRow.onlinetime <= 15}<span class="ally-status ally-status--away">{$memberListRow.onlinetime} {$LNG.al_memberlist_min}</span>{else}<span class="ally-status ally-status--off">{$LNG.al_memberlist_off}</span>{/if}{else}-{/if}</td>
					</tr>
				{/foreach}
				</tbody>
			</table>
		</div>
	</section>
</div>
{/block}
{block name="script" append}
<script src="scripts/base/jquery.tablesorter.js?v={$REV}"></script>
<script>$(function() {
	$("#memberList").tablesorter({
		headers: {
			0: { sorter: false },
			3: { sorter: false }
		},
		debug: false
	});
});</script>
{/block}
