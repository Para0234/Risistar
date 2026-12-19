<div class="rs-panel rs-panel-wide spy-card{if $card.pinned} is-pinned{/if}{if $card.is_new} is-new{/if}" tabindex="0" data-id="{$card.report_id}" data-latest="{$card.latest_id}" data-count="{$card.count}" data-time="{$card.sort_time}" data-dist="{$card.sort_dist}" data-res="{$card.sort_res}"{if $card.fleet.seen} data-fleet="{$card.fleet.total}"{/if}{if $card.defense.seen} data-defense="{$card.defense.total}"{/if} data-type="{$card.planet_type}" data-search="{$card.search|escape:'html'}">
<table class="rs-panel spy-card-table"><tbody>
	<tr><th colspan="2">
		<div class="spy-card-head">
			{if $isOwnIntel}<button type="button" class="spy-card-del" data-delbody title="{$LNG.spy_cards_delete_body}" aria-label="{$LNG.spy_cards_delete_body}"></button>{/if}
			<span class="spy-card-name">{if $card.planet_type == 3}<span class="spy-moon-icon" role="img" aria-label="{$LNG.fcm_moon}"></span>{/if}<span class="spy-card-planet" title="{$card.name|escape:'html'}">{$card.name|escape:'html'}</span><a class="spy-card-coords" href="game.php?page=galaxy&amp;galaxy={$card.galaxy}&amp;system={$card.system}" data-stop>[{$card.galaxy}:{$card.system}:{$card.planet}]</a></span>
			<span class="spy-card-user" title="{$card.username|escape:'html'}">{$card.username|escape:'html'}</span>
		</div>
		<div class="spy-card-meta" title="{$card.date}">{if $card.planet_type == 3}{$LNG.spy_type_moon}{else}{$LNG.spy_type_planet}{/if} · <b{if $card.pinned} class="is-old"{/if}>{$card.age}</b> · {if $card.destroyed}<span class="spy-card-destroyed">{$LNG.spy_destroyed_short}</span>{else}<span class="spy-counter" title="{$LNG.spy_cards_counter_title}{$LNG.spy_counter_hint}">{$LNG.spy_cards_counter|sprintf:$card.chance}</span>{/if} · {$card.date}</div>
	</th></tr>
	{if $card.pinned}<tr><td colspan="2" class="spy-old-line"><span class="rs-icon rs-icon-pin" aria-hidden="true"></span>{$LNG.spy_cards_old} · <button type="button" class="spy-link" data-unpin>{$LNG.spy_cards_back}</button></td></tr>{/if}
	{if $card.activity}<tr><th colspan="2" class="spy-card-sub">{$LNG.spy_cards_resources}<span class="spy-activity">{$LNG.spy_activity} <b>{$card.activity|escape:'html'}</b></span></th></tr>{/if}
	{if $card.resources === null}
	{foreach [901, 902, 903] as $resId}
	<tr><td class="spy-res"><img alt="" src="{$dpath}images/{$resId}.png">{$LNG.tech.{$resId}}</td><td class="spy-val spy-unknown" title="{$LNG.spy_cards_unseen_detail}">?</td></tr>
	{/foreach}
	{else}
	{foreach $card.resources as $resId => $amount}
	<tr><td class="spy-res"><img alt="" src="{$dpath}images/{$resId}.png">{$LNG.tech.{$resId}}</td><td class="spy-val">{$amount|number}</td></tr>
	{/foreach}
	{/if}
	{foreach ['fleet', 'defense'] as $part}
	{$unit = $card.$part}
	<tr><th colspan="2" class="spy-card-sub">{if $part == 'fleet'}{$LNG.spy_cards_fleet}{else}{$LNG.spy_cards_defense}{/if}<span>{if $unit.seen}<b>{$unit.total|number}</b>{else}<b class="spy-unknown" title="{$LNG.spy_cards_unseen_detail}">?</b>{/if} {$LNG.spy_cards_pts}</span></th></tr>
	{if !$unit.seen}
	<tr><td colspan="2" class="spy-unseen">{$LNG.spy_cards_unseen}</td></tr>
	{elseif !$unit.top}
	<tr><td colspan="2" class="spy-none">{if $part == 'fleet'}{$LNG.spy_cards_no_fleet}{else}{$LNG.spy_cards_no_defense}{/if}</td></tr>
	{else}
	<tr><td colspan="2"><div class="spy-top"><span class="spy-class-icon spy-ci-{$unit.top.icon}" aria-hidden="true"></span><span>{$unit.top.name} ×{$unit.top.count|number}</span><em>{$unit.top.share} %</em></div></td></tr>
	{/if}
	{/foreach}
</tbody></table>
<div class="spy-card-foot">
	<a href="{$card.attack_url}" class="spy-action spy-action-attack" data-stop><span class="spy-action-icon" aria-hidden="true"></span>{$LNG.type_mission_1}</a>
	{if $card.sim_url}<a href="{$card.sim_url}" class="spy-action spy-action-sim" data-stop><span class="spy-action-icon" aria-hidden="true"></span>{$LNG.fl_simulate}</a>{/if}
	{if $card.count > 1}<button type="button" class="spy-card-count" data-histbtn aria-haspopup="listbox" aria-expanded="false" aria-controls="spyRecentMenu">{$LNG.spy_cards_reports|sprintf:$card.count}<span class="spy-history-caret" aria-hidden="true"></span></button><template class="spy-recent">{foreach $card.recent as $recent}<div class="spy-recent-row"><button type="button" class="spy-history-option" role="option" data-pick="{$recent.id}"{if $recent.shown} aria-selected="true"{/if}><b>{$recent.age}</b>{$recent.date}{if $recent.latest}<span class="spy-badge">{$LNG.spy_cards_latest}</span>{/if}</button>{if $isOwnIntel && $recent.latest}<span class="spy-recent-del" aria-hidden="true"></span>{elseif $isOwnIntel}<button type="button" class="spy-recent-del" data-recentdel="{$recent.id}" title="{$LNG.spy_delete}" aria-label="{$LNG.spy_delete}"></button>{/if}</div>{/foreach}{if $card.count > count($card.recent)}<button type="button" class="spy-history-option spy-recent-all" data-pickall>{$LNG.spy_cards_all_reports|sprintf:$card.count}</button>{/if}</template>{/if}
</div>
</div>
