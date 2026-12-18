{include file="overall_header.tpl"}
<style>{literal}
.xps {max-width:1280px;margin:auto;text-align:left;font-variant-numeric:tabular-nums}
.xps h2 {font-size:15px;margin:22px 0 10px}
.xps nav,.xps .filters {display:flex;flex-wrap:wrap;align-items:center;gap:6px}
.xps .filters {justify-content:space-between;margin:16px 0;gap:12px}
.xps .adm-quick-tab {padding:8px 10px}
.xps dl {display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.xps dl div {padding:14px;background:#171f2a;border:1px solid #293849;border-radius:6px;overflow-wrap:anywhere}
.xps dt {color:#b4c3d6;font-size:12px}
.xps dd {margin:6px 0 0;font-size:19px;color:#edf5ff;font-weight:600}
.xps .outcomes {grid-template-columns:repeat(6,minmax(0,1fr))}
.xps .outcomes dd {font-size:16px}
.xps .scroll {overflow-x:auto}
.xps table {width:100%;white-space:nowrap}
.xps table :is(td,th) {text-align:right}
.xps table :is(td,th):first-child {text-align:left;position:sticky;left:0;box-shadow:1px 0 #344253}
.xps .negative {color:#fda4af}
.xps .positive {color:#6ee7b7}
.xps .account {margin-left:10px;font-size:11px}
@media(max-width:850px) {
 .xps dl,.xps .outcomes {grid-template-columns:repeat(2,minmax(0,1fr))}
 .xps dl div {padding:10px}
 .xps dd {font-size:16px}
}
{/literal}</style>
<div class="xps">
	{if $owner}<a href="{$listUrl|escape}">← {$LNG.xps_players}</a>{/if}
	<h1>{$LNG.xps_menu} · {$heading|escape}</h1>
	{if $owner}<h2>{if $name}{$name|escape} <a class="account" href="admin.php?page=accountdata&amp;id_u={$owner}">{$LNG.xps_account} ↗</a>{else}#{$owner}{/if}</h2>{/if}
	<div class="filters">
		<nav>{foreach $periods as $n}
			<a class="adm-quick-tab{if $period == $n} is-active{/if}" href="{$links[$n]|escape}">{$LNG["xps_$n"]}</a>
		{/foreach}</nav>
		<nav>
			<a class="adm-quick-tab{if !$points} is-active{/if}" href="{$links.metal|escape}" title="{$metalRate|escape}">{$LNG.xps_metal}</a>
			<a class="adm-quick-tab{if $points} is-active{/if}" href="{$links.points|escape}">{$LNG.xps_points}</a>
		</nav>
	</div>
	<dl>
		{foreach $columns as $key}
		<div><dt>{$LNG["xps_$key"]}</dt><dd{if $key == 'net'} class="{$total.sign}"{/if}>
			{$total[$key]}
		</dd></div>
		{/foreach}
	</dl>
	<h2>{$LNG.xps_outcomes}</h2>
	<dl class="outcomes">
		{foreach $counts as $key => $count}<div><dt>{$LNG["xps_$key"]|escape}</dt><dd>{$count}</dd></div>{/foreach}
	</dl>
	<h2>{$LNG.xps_ships_found}</h2>
	{if !$found}<p>{$LNG.xps_empty}</p>{else}
	<dl class="outcomes">
		{foreach $found as $ship}<div><dt>{$ship.name|escape}</dt><dd>{$ship.amount}</dd></div>{/foreach}
	</dl>
	{/if}
	{foreach $sections as $section => $rows}
	<h2>{$LNG["xps_$section"]}</h2>
	{if !$rows}<p>{$LNG.xps_empty}</p>{else}
	<div class="scroll">
	<table>
		<thead><tr>
			<th>{if $owner}{$LNG.xps_date}{else}{$LNG.xps_player}{/if}</th>
			{if $section == 'recent'}<th>{$LNG.xps_sector}</th><th>{$LNG.xps_outcome}</th>{/if}
			{foreach $columns as $key}
				{if $section == 'recent' && $key == 'trips'}{continue}{/if}
				<th>{if !$owner && isset($links[$key])}
					<a href="{$links[$key]|escape}">{$LNG["xps_$key"]} {if $sort == $key}{if $asc}↑{else}↓{/if}{else}↕{/if}</a>
				{else}{$LNG["xps_$key"]}{/if}</th>
			{/foreach}
		</tr></thead>
		<tbody>
		{foreach $rows as $row}
			<tr>
				{if !$owner}
				<td><a href="{$listUrl|escape}&amp;owner={$row.owner}">{if $row.username}{$row.username|escape}{else}#{$row.owner}{/if}</a>
					{if $row.username}<a class="account" href="admin.php?page=accountdata&amp;id_u={$row.owner}">{$LNG.xps_account} ↗</a>{/if}</td>
				{else}
				<td>{$row.date}</td>
				{if $section == 'recent'}<td>[{$row.galaxy}:{$row.solar_system}]</td><td>{$row.result|escape}</td>{/if}
				{/if}
				{foreach $columns as $key}
					{if $section == 'recent' && $key == 'trips'}{continue}{/if}
					<td{if $key == 'net'} class="{$row.sign}"{/if}>{$row[$key]}</td>
				{/foreach}
			</tr>
		{/foreach}
		</tbody>
	</table>
	</div>
	{/if}
	{/foreach}
	{if !$owner && $pages > 1}
	<nav>
		{if $pg > 1}<a class="adm-quick-tab" href="{$prevUrl|escape}">← {$LNG.xps_prev}</a>{/if}
		{$pg} / {$pages}
		{if $pg < $pages}<a class="adm-quick-tab" href="{$nextUrl|escape}">{$LNG.xps_next} →</a>{/if}
	</nav>
	{/if}
</div>
{include file="overall_footer.tpl"}
