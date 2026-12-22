{block name="title" prepend}{$LNG.lm_battlesim}{/block}
{block name="content"}
{include file="shared.attackPresets.tpl"}
{if $legacyEngine}<div class="sim-note">{$LNG.sim_tools.legacy}</div>{/if}
{if $old}
<form id="form" name="battlesim" class="battlesim-page">
	<input type="hidden" name="docked" value="{if $docked}1{else}0{/if}">
	{if $sourceSpy}<input type="hidden" name="spy" value="{$sourceSpy}"><input type="hidden" name="keepDefender" value="1">{/if}
	<input type="hidden" name="slots" id="slots" value="{$Slots + 1}">
	<table class="battlesim-shell">
		<tr>
			<th>{$LNG.lm_battlesim}</th>
		</tr>
		<tr>
			<td>
				<div class="battlesim-steal">
					<span class="battlesim-steal-label">{$LNG.bs_steal}</span>
					<label class="battlesim-field">{$LNG.tech.901} <input class="battlesim-qty" type="text" size="10" value="{if isset($battleinput.0.1.901)}{$battleinput.0.1.901}{else}0{/if}" name="battleinput[0][1][901]"></label>
					<label class="battlesim-field">{$LNG.tech.902} <input class="battlesim-qty" type="text" size="10" value="{if isset($battleinput.0.1.902)}{$battleinput.0.1.902}{else}0{/if}" name="battleinput[0][1][902]"></label>
					<label class="battlesim-field">{$LNG.tech.903} <input class="battlesim-qty" type="text" size="10" value="{if isset($battleinput.0.1.903)}{$battleinput.0.1.903}{else}0{/if}" name="battleinput[0][1][903]"></label>
				</div>
			</td>
		</tr>
		<tr>
			<td class="left"><input class="battlesim-add" type="button" onClick="return add();" value="{$LNG.bs_add_acs_slot}"></td>
		</tr>
		<tr>
			<td class="transparent battlesim-tabs-cell">
				<div id="tabs">
					<ul>
						{section name=tab start=0 loop=$Slots}<li><a href="#tabs-{$smarty.section.tab.index}">{$LNG.bs_acs_slot} {$smarty.section.tab.index + 1}</a></li>{/section}
					</ul>
					{section name=content start=0 loop=$Slots}
					<div id="tabs-{$smarty.section.content.index}" class="battlesim-slot">
						<table class="battlesim-grid">
							<tr>
								<th>{$LNG.bs_techno}</th>
								<th>{$LNG.bs_atter}</th>
								<th>{$LNG.bs_deffer}</th>
							</tr>
							<tr>
								<td></td>
								<td><button type="button" class="reset">{$LNG.bs_reset}</button></td>
								<td><button type="button" class="reset">{$LNG.bs_reset}</button></td>
							</tr>
							{$slot = $smarty.section.content.index}
							{foreach [109,110,111] as $tid}
							<tr>
								<td class="battlesim-label-cell"><span class="battlesim-name">{$LNG.tech.$tid}</span></td>
								{foreach [0,1] as $side}
								<td class="sim-tech"><div class="sim-tech-row">
									<input class="battlesim-qty" type="text" size="10" value="{if isset($battleinput.$slot.$side.$tid)}{$battleinput.$slot.$side.$tid}{else}0{/if}" name="battleinput[{$slot}][{$side}][{$tid}]">
									<span class="sim-bonus"><i>+</i><input class="battlesim-bonus" type="text" inputmode="decimal" name="battlebonus[{$slot}][{$side}][{$tid}]" value="{$battlebonus.$slot.$side.$tid|default:0}" aria-label="{$LNG.sim_tools.bonus}"><i>%</i></span>
									{if $side && !$slot && (!empty($missing.100) || !empty($missing.101))}<b class="sim-unknown" title="{$LNG.sim_tools.unseen}">?</b>{/if}
								</div></td>
								{/foreach}
							</tr>
							{/foreach}
						</table>
						<div class="battlesim-cols{if $smarty.section.content.index > 0} battlesim-cols-single{/if}">
							<table class="battlesim-grid">
								<tr>
									<th>{$LNG.bs_names}</th>
									<th>{$LNG.bs_atter}</th>
									<th>{$LNG.bs_deffer}{if !$smarty.section.content.index && !empty($missing.200)} <small class="sim-missing">{$LNG.sim_tools.unseen}</small>{/if}</th>
								</tr>
								<tr>
									<td></td>
									<td><button type="button" class="reset">{$LNG.bs_reset}</button></td>
									<td><button type="button" class="reset">{$LNG.bs_reset}</button></td>
								</tr>
								{foreach $fleetList as $id}{if isset($offSeason.$id)}{continue}{/if}
								<tr>
									<td class="battlesim-label-cell"><span class="battlesim-name">{$LNG.tech.$id}</span></td>
									<td><input class="battlesim-qty" type="text" size="10" value="{if isset($battleinput.{$smarty.section.content.index}.0.$id)}{$battleinput.{$smarty.section.content.index}.0.$id}{else}0{/if}" name="battleinput[{$smarty.section.content.index}][0][{$id}]"></td>
									<td><input class="battlesim-qty" type="text" size="10" value="{if isset($battleinput.{$smarty.section.content.index}.1.$id)}{$battleinput.{$smarty.section.content.index}.1.$id}{else}0{/if}" name="battleinput[{$smarty.section.content.index}][1][{$id}]"></td>
								</tr>
								{/foreach}
							</table>
							{if $smarty.section.content.index == 0}
							<table class="battlesim-grid">
								<tr>
									<th>{$LNG.bs_defense_names}</th>
									<th>{$LNG.bs_atter}</th>
									<th>{$LNG.bs_deffer}{if !$smarty.section.content.index && !empty($missing.400)} <small class="sim-missing">{$LNG.sim_tools.unseen}</small>{/if}</th>
								</tr>
								<tr>
									<td></td>
									<td></td>
									<td><button type="button" class="reset">{$LNG.bs_reset}</button></td>
								</tr>
								{foreach $defensiveList as $id}{if isset($offSeason.$id)}{continue}{/if}
								<tr>
									<td class="battlesim-label-cell"><span class="battlesim-name">{$LNG.tech.$id}</span></td>
									<td>-</td>
									<td><input class="battlesim-qty" type="text" size="10" value="{if isset($battleinput.{$smarty.section.content.index}.1.$id)}{$battleinput.{$smarty.section.content.index}.1.$id}{else}0{/if}" name="battleinput[{$smarty.section.content.index}][1][{$id}]"></td>
								</tr>
								{/foreach}
							</table>
							{/if}
						</div>
					</div>
					{/section}
				</div>
			</td>
		</tr>
	</table>
	<input type="hidden" name="galaxy" value="{$target.0}">
	<input type="hidden" name="system" value="{$target.1}">
	<input type="hidden" name="planet" value="{$target.2}">
	<input type="hidden" name="planettype" value="{$targetType}">
	<div class="battlesim-actions">
		<input type="button" id="sim-start" value="{$LNG.bs_send}">
		<input type="button" class="reset-all" value="{$LNG.bs_cancel}">
	</div>
</form>
{else}
<section class="sim sim-import">
	{include file="shared.simulators.tabs.tpl"}
	<div class="sim-target">
		<form action="game.php?page=battleSimulator" method="post">
			<input class="sim-coords" name="coords" required placeholder="1:33:7" aria-label="{$LNG.sim_tools.target}" value="{if $target.0}{$target.0}:{$target.1}:{$target.2}{/if}">
			<input type="hidden" name="planettype" value="{$targetType}">
			<span class="sim-seg sim-type" role="group">
				<button type="button" data-type="1" aria-pressed="{if $targetType == 3}false{else}true{/if}">{$LNG.sim_tools.planet}</button>
				<button type="button" data-type="3" aria-pressed="{if $targetType == 3}true{else}false{/if}">{$LNG.sim_tools.moon}</button>
			</span>
			<button class="btn">{$LNG.bs_page.loadSpy}</button>
		</form>
		<span class="sim-sep"></span>
		<details class="sim-more" name="sim-tool"{if $rid} open{/if}>
			<summary class="btn ghost">{$LNG.sim_tools.replayOpen}</summary>
			<form action="game.php?page=battleSimulator" method="post" class="sim-link">
				<input name="replay" required placeholder="{$LNG.sim_tools.link}" aria-label="{$LNG.sim_tools.link}">
				<button class="btn">{$LNG.sim_tools.replay}</button>
			</form>
		</details>
		<details class="sim-more" name="sim-tool">
			<summary class="btn ghost">{$LNG.sim_tools.pasteOpen}</summary>
			<form action="game.php?page=battleSimulator" method="post" class="sim-paste">
				<textarea name="spytext" rows="6" required placeholder="{$LNG.sim_tools.pasteHint}" aria-label="{$LNG.sim_tools.pasteHint}"></textarea>
				<button class="btn">{$LNG.sim_tools.pasteLoad}</button>
			</form>
		</details>
	</div>
	{if $notice}<div class="sim-seen">{$notice|escape}{if $noticeName} · <b>{$noticeName|escape}</b>{/if}{foreach $unseen as $part} · {$part}{/foreach}</div>{/if}
	<form id="form" name="battlesim" class="sim-form show-0">
		<input type="hidden" name="docked" value="{if $docked}1{else}0{/if}">
		{if $sourceSpy}<input type="hidden" name="spy" value="{$sourceSpy}"><input type="hidden" name="keepDefender" value="1">{/if}
		{if $rid}<input type="hidden" name="replay" value="{$rid}">{/if}
		<input type="hidden" name="slots" id="slots" value="{$Slots}">
		<input type="hidden" name="galaxy" value="{$target.0}">
		<input type="hidden" name="system" value="{$target.1}">
		<input type="hidden" name="planet" value="{$target.2}">
		<input type="hidden" name="planettype" value="{$targetType}">
		<div class="sim-tools-row">
			<input type="search" class="sim-search" placeholder="{$LNG.bs_page.search}" aria-label="{$LNG.bs_page.search}">
			<label><input type="checkbox" class="sim-present"> {$LNG.bs_page.present}</label>
			{if $offSeason}<label class="sim-all"><input type="checkbox" class="sim-allunits"> {$LNG.bs_page.allUnits}</label>{/if}
			<span class="sim-sp"></span>
			<button type="button" class="btn ghost" data-fold="1">{$LNG.bs_page.open}</button>
			<button type="button" class="btn ghost" data-fold="0">{$LNG.bs_page.shut}</button>
		</div>
		<div class="sim-seg sim-phone-tabs" role="group">
			<button type="button" data-show="0" aria-pressed="true">{$LNG.bs_atter}</button>
			<button type="button" data-show="1" aria-pressed="false">{$LNG.bs_deffer}</button>
		</div>
		<table class="sim-grid">
			<thead>
				<tr>
					<th></th>
					{foreach [0,1] as $side}
					<th class="sim-col" data-side="{$side}">
						<b class="{if $side}def{else}att{/if}">{if $side}{$LNG.bs_deffer}{else}{$LNG.bs_atter}{/if}</b>
						<div class="sim-chips" data-side="{$side}">
							{section name=c loop=$Slots}{$s = $smarty.section.c.index}
							<button type="button" class="sim-chip" data-slot="{$s}" aria-pressed="{if $s}false{else}true{/if}">{if !$side}{($s + 1)|string_format:$LNG.bs_page.fleet}{elseif $s}{$s|string_format:$LNG.bs_page.ally}{elseif $targetType == 3}{$LNG.bs_page.moon}{else}{$LNG.bs_page.planet}{/if}</button>
							{/section}
							<button type="button" class="sim-chip sim-chip-add" title="{if $side}{$LNG.bs_page.addAlly}{else}{$LNG.bs_page.addFleet}{/if}" aria-label="{if $side}{$LNG.bs_page.addAlly}{else}{$LNG.bs_page.addFleet}{/if}">+</button>
						</div>
						<div class="sim-acts">
							{if $side}<button type="button" class="btn ghost" id="dock-defence">{$LNG.bs_page.dockDefence}</button>{else}<button type="button" class="btn ghost" id="dock">{$LNG.sim_tools.dock}</button>
							<select id="sim-preset" aria-label="Charger un raccourci d’attaque" hidden><option value="">Raccourcis</option></select>{/if}
							<button type="button" class="btn ghost" data-clear="{$side}">{$LNG.bs_page.clear}</button>
						</div>
					</th>
					{/foreach}
				</tr>
			</thead>
			<tbody class="sim-group sim-open">
				<tr class="sim-group-head">
					<td><button type="button" class="sim-fold" aria-expanded="true"><span class="sim-chevron" aria-hidden="true"></span>{$LNG.bs_page.tech}</button></td>
					<td class="t" data-side="0"></td><td class="t" data-side="1"></td>
				</tr>
				{foreach [109,110,111] as $tid}
				<tr class="sim-fixed">
					<td class="n"><span class="nm"><img src="{$dpath}gebaeude/{$tid}.gif?v={$REV}" alt="">{$LNG.tech.$tid}</span></td>
					{foreach [0,1] as $side}
					<td class="v" data-side="{$side}">
						{section name=s loop=$Slots}{$slot = $smarty.section.s.index}
						{* a replayed report gives each player's total in %, bonuses included *}
						{$percent = $rid && in_array($slot, $percentSlots.$side) && ($side || !$docked || $slot)}
						<span class="sim-slot sim-tech-row" data-slot="{$slot}"{if $slot} hidden{/if}{if $percent} data-percent{/if}>
							<input class="sim-lv" inputmode="decimal" name="battleinput[{$slot}][{$side}][{$tid}]" value="{$battleinput.$slot.$side.$tid|default:0}" aria-label="{$LNG.tech.$tid}">
							<i>+</i><input class="sim-pc" inputmode="decimal" name="battlebonus[{$slot}][{$side}][{$tid}]" value="{if !$percent}{$battlebonus.$slot.$side.$tid|default:0}{/if}"{if $percent} disabled{/if} aria-label="{$LNG.sim_tools.bonus}"><i>%</i>
							{if $side && !$slot && (!empty($missing.100) || !empty($missing.101))}<b class="sim-unknown" title="{$LNG.sim_tools.unseen}">?</b>{/if}
						</span>
						{/section}
						<span class="no">—</span>
					</td>
					{/foreach}
				</tr>
				{/foreach}
				<tr class="sim-fixed sim-cargo-row">
					<td class="n"><span class="nm">{$LNG.bs_page.cargo}</span></td>
					<td class="v" data-side="0">
						{section name=s loop=$Slots}{$slot = $smarty.section.s.index}
						<span class="sim-slot sim-cargo" data-slot="{$slot}"{if $slot} hidden{/if}><input class="sim-pc" inputmode="decimal" name="battlecargo[{$slot}]" value="{$battlecargo.$slot|default:0}" aria-label="{$LNG.bs_page.cargo}"><i>%</i></span>
						{/section}
						<span class="no">—</span>
					</td>
					<td class="v sim-planet-only" data-side="1"><span class="sim-slot sim-res" data-slot="0">{foreach [901,902,903] as $res}<label>{$LNG.tech.$res} <input class="sim-n" inputmode="numeric" name="battleinput[0][1][{$res}]" value="{$battleinput.0.1.$res|default:0}"></label>{/foreach}</span><span class="no">—</span></td>
				</tr>
			</tbody>
			{foreach $unitGroups as $group}
			<tbody class="sim-group{if $group.static} sim-static{/if}">
				<tr class="sim-group-head">
					<td><button type="button" class="sim-fold" aria-expanded="true"><span class="sim-chevron" aria-hidden="true"></span>{$group.label}<span class="cnt">{$group.ids|count}</span></button></td>
					<td class="t" data-side="0"></td><td class="t" data-side="1"></td>
				</tr>
				{foreach $group.ids as $id}
				<tr class="sim-unit{if isset($offSeason.$id)} sim-off{/if}">
					<td class="n"><span class="nm"><img src="{$dpath}gebaeude/{$id}.gif?v={$REV}" alt="">{$LNG.tech.$id}</span></td>
					{if $group.static || isset($group.planetOnly.$id)}
					<td class="v is-empty" data-side="0"><span class="no">—</span></td>
					<td class="v sim-planet-only" data-side="1"><input class="sim-slot sim-n" data-slot="0" inputmode="numeric" name="battleinput[0][1][{$id}]" value="{$battleinput.0.1.$id|default:0}" aria-label="{$LNG.tech.$id}"><span class="no">—</span></td>
					{else}
					{foreach [0,1] as $side}
					<td class="v" data-side="{$side}">{section name=s loop=$Slots}{$slot = $smarty.section.s.index}<input class="sim-slot sim-n" data-slot="{$slot}"{if $slot} hidden{/if} inputmode="numeric" name="battleinput[{$slot}][{$side}][{$id}]" value="{$battleinput.$slot.$side.$id|default:0}" aria-label="{$LNG.tech.$id}">{/section}<span class="no">—</span></td>
					{/foreach}
					{/if}
				</tr>
				{/foreach}
			</tbody>
			{/foreach}
		</table>
		<div class="sim-run">
			<span class="sim-sum"></span>
			<label class="sub">{$LNG.bs_series.runs} <input id="sim-count" type="number" min="1" max="10000" required value="{$simRuns}"></label>
			<button type="button" class="btn primary" id="sim-start">{$LNG.bs_send}</button>
			<button type="button" class="btn ghost" id="sim-reset">{$LNG.bs_cancel}</button>
		</div>
	</form>
</section>
{/if}
<link rel="stylesheet" href="styles/resource/css/ingame/simulator.css?v={$REV}">
{if !$old}
<section class="sim" id="sim-results" hidden>
	<div class="bar">
		<span><strong>{$LNG.bs_series.result}</strong> · <span id="sim-status" role="status"></span></span>
		<span>
			<a class="btn" id="sim-attack" data-attack-choice hidden>Attaquer</a>
			<button class="btn" id="sim-stop">{$LNG.bs_series.stop}</button>
			<button class="btn" id="sim-again">{$LNG.bs_series.again}</button>
			<button class="btn" id="sim-edit">{$LNG.bs_series.edit}</button>
		</span>
	</div>
	{if $rid}<div class="sim-note">{$notice|escape} · <span class="sim-real">▼ {$LNG.bs_series.real}</span></div>{/if}
	<div class="prog"><i></i></div>
	<div id="sim-summary"></div>
	<div class="foot">
		{foreach ['typical','best','worst'] as $choice}
		<button class="btn" data-report="{$choice}">{$LNG.bs_series.$choice}</button>
		{/foreach}
	</div>
</section>
{/if}
<script type="application/json" id="sim-data">{$series nofilter}</script>
<script src="scripts/game/combat/loot.js?v={$REV}" defer></script>
<script src="scripts/game/combat/series-report.js?v={$REV}-ships" defer></script>
{if !$old}<script src="scripts/game/combat/series-form.js?v={$REV}-attack2" defer></script>{/if}
<script src="scripts/game/combat/series.js?v={$REV}-attack2" defer></script>
{/block}
