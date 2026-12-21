<div class="rs-panel-head">
	<h2 class="rs-panel-title">{if $card.planet_type == 3}<span class="spy-moon-icon" role="img" aria-label="{$LNG.fcm_moon}"></span> {/if}{$card.name|escape:'html'} <a class="spy-card-coords" href="game.php?page=galaxy&amp;galaxy={$card.galaxy}&amp;system={$card.system}">[{$card.galaxy}:{$card.system}:{$card.planet}]</a></h2>
	<button type="button" class="empire-settings-close" data-close aria-label="{$LNG.spy_filter_close}"></button>
	<div class="spy-card-meta">{if $card.planet_type == 3}{$LNG.spy_type_moon}{else}{$LNG.spy_type_planet}{/if} · <span class="spy-card-user">{$card.username|escape:'html'}</span> · {if $card.destroyed}<span class="spy-card-destroyed">{$LNG.spy_destroyed_short}</span>{else}<span class="spy-counter" title="{$LNG.spy_cards_counter_title}{$LNG.spy_counter_hint}">{$LNG.spy_cards_counter|sprintf:$card.chance}</span>{/if}</div>
</div>
<div class="spy-drawer-body">
	<div class="spy-drawer-state{if $card.pinned} spy-old-line{/if}">
		{if $card.pinned}<span class="rs-icon rs-icon-pin" aria-hidden="true"></span>{/if}
		<span class="spy-card-meta"><b{if $card.pinned} class="is-old"{/if}>{$card.age}</b> · {if $card.pinned}{$LNG.spy_cards_old_line|sprintf:$card.date}{else}{$LNG.spy_cards_latest_line|sprintf:$card.date}{/if}</span>
		<span class="sp"></span>
		{if $card.pinned}<button type="button" class="spy-link" data-unpin>{$LNG.spy_cards_back}</button>{/if}
	</div>
	<div class="spy-drawer-acts">
		<a href="{$card.attack_url}" class="spy-action spy-action-attack"><span class="spy-action-icon" aria-hidden="true"></span>{$LNG.type_mission_1}</a>
		{if $card.sim_url}<a href="{$card.sim_url}" class="spy-action spy-action-sim"><span class="spy-action-icon" aria-hidden="true"></span>{$LNG.fl_simulate}</a>{/if}
	</div>
	<table class="rs-panel rs-panel-wide spy-detail spy-hist"><tbody>
		<tr><th colspan="7">{$LNG.spy_cards_history}<span>{if $card.count > 1}{$LNG.spy_cards_reports|sprintf:$card.count} · {$LNG.spy_cards_history_hint}{else}{$LNG.spy_cards_report_one}{/if}</span></th></tr>
		<tr class="spy-colhead"><td>{$LNG.spy_sort_time}</td><td class="num">{$LNG.spy_cards_col_age}</td><td class="num spy-hide-sm">{$LNG.tech.901}</td><td class="num">{$LNG.spy_cards_fleet}</td><td class="num">{$LNG.spy_cards_defense}</td><td class="num spy-hide-sm">{$LNG.spy_cards_col_counter}</td><td></td></tr>
		{foreach $drawer.history as $row}
		<tr data-view="{$row.id}" class="{if $row.latest}is-latest{/if}{if $row.view} is-view{/if}">
			<td class="spy-hist-date">{$row.date}{if $row.latest}<span class="spy-badge">{$LNG.spy_cards_latest}</span>{/if}{if $row.view}<span class="spy-badge">{$LNG.spy_cards_shown}</span>{/if}</td>
			<td class="num">{$row.age}</td>
			<td class="num spy-hide-sm">{if $row.metal === null}<span class="spy-unknown" title="{$LNG.spy_cards_unseen_detail}">?</span>{else}{$row.metal|number}{/if}</td>
			<td class="num">{if $row.fleet === null}<span class="spy-unknown" title="{$LNG.spy_cards_unseen_detail}">?</span>{else}{$row.fleet|number}{/if}</td>
			<td class="num">{if $row.defense === null}<span class="spy-unknown" title="{$LNG.spy_cards_unseen_detail}">?</span>{else}{$row.defense|number}{/if}</td>
			<td class="num spy-hide-sm">{$row.chance} %</td>
			<td class="num">{if $isOwnIntel}<button type="button" class="spy-hist-del spy-action-delete" data-delrep="{$row.id}" title="{$LNG.spy_delete}" aria-label="{$LNG.spy_delete}"><span class="spy-action-icon" aria-hidden="true"></span></button>{/if}</td>
		</tr>
		{/foreach}
	</tbody></table>
	<div class="spy-detail-grid">
		{foreach $drawer.sections as $section}
		<table class="rs-panel rs-panel-wide spy-detail"><tbody>
			<tr><th colspan="{if $section.points}3{else}2{/if}">{$section.label}{if $section.points}<span>{if $section.seen}{$section.total|number}{else}<b class="spy-unknown">?</b>{/if} {$LNG.spy_cards_pts}</span>{elseif $section.class == 900 && $card.activity}<span class="spy-activity">{$LNG.spy_activity} <b>{$card.activity|escape:'html'}</b></span>{/if}</th></tr>
			{if !$section.seen}
			<tr><td colspan="3" class="spy-unseen">{$LNG.spy_cards_unseen_detail}</td></tr>
			{elseif !$section.rows}
			<tr><td colspan="3" class="spy-none">{$section.empty}</td></tr>
			{else}
			<tr class="spy-colhead"><td>{if $section.level}{$LNG.spy_cards_col_element}{elseif $section.class == 900}{$LNG.spy_cards_col_resource}{else}{$LNG.spy_cards_col_unit}{/if}</td><td class="num">{if $section.level}{$LNG.spy_cards_col_level}{elseif $section.class == 900}{$LNG.spy_cards_col_stock}{else}{$LNG.spy_cards_col_number}{/if}</td>{if $section.points}<td class="num">{$LNG.spy_cards_pts}</td>{/if}</tr>
			{foreach $section.rows as $row}
			<tr><td>{if $row.icon}<span class="spy-class-icon spy-ci-{$row.icon}" aria-hidden="true"></span>{elseif $row.image}<img alt="" src="{$dpath}images/{$row.id}.png">{/if}{$row.name}</td><td class="num">{$row.amount|number}{if $row.bonus} <small class="spy-bonus" title="{$row.total}">{$row.bonus}</small>{/if}</td>{if $section.points}<td class="num">{$row.points|number}</td>{/if}</tr>
			{/foreach}
			{/if}
			{if $section.flyTime}<tr><td>{$LNG.spy_fly_time}</td><td class="num">{$section.flyTime}</td></tr>{/if}
		</tbody></table>
		{/foreach}
	</div>
</div>
