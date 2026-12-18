{block name="title" prepend}{$labels.title}{/block}
{block name="content"}
<link rel="stylesheet" href="styles/resource/css/ingame/fleet-speed.css?v={$REV}">
<link rel="stylesheet" href="styles/resource/css/ingame/simulator.css?v={$REV}">
<section class="sim sim-tools">
	{if !$tool}<header class="bar"><strong>{$labels.title}</strong></header>{/if}
	{include file="shared.simulators.tabs.tpl"}
	{if $tool}
	<form method="post" class="sim-calc">
		{if $tool == 'cost'}
		<input type="hidden" name="kind" value="{$kind}">
		<input type="hidden" name="element" value="{$element}">
		<input type="hidden" name="pick" value="">
		{$icons = ['build'=>'nav-buildings', 'tech'=>'nav-research', 'fleet'=>'nav-shipyard', 'defense'=>'nav-defense']}
		<div class="sim-picker{if $rows || $mailRows} folded{/if}">
			{foreach $groups as $group=>$ids}
			<input class="sim-pick-choice" type="radio" name="pickgroup" id="pick-{$group}" form="none"{if $group == $kind} checked{/if}>
			<label for="pick-{$group}" class="sim-pick-tab {$icons.$group}" title="{$labels.$group}" onclick="this.parentNode.classList.remove('folded')"><span>{$labels.$group}</span></label>
			{/foreach}
			{foreach $groups as $group=>$ids}
			<div class="sim-pick-list sim-pick-{$group}">
				{foreach $ids as $id}<button type="button" class="sim-pick{if $id == $element} selected{/if}" value="{$id}" title="{$LNG.tech.$id}" onclick="this.form.pick.value = this.value; this.form.requestSubmit();"><img src="{$dpath}gebaeude/{$id}.gif?v={$REV}" alt="" width="32" height="32" loading="lazy"><span>{$LNG.tech.$id}</span></button>{/foreach}
			</div>
			{/foreach}
			<button type="button" class="sim-pick-current" onclick="this.parentNode.classList.toggle('folded')"><img src="{$dpath}gebaeude/{$element}.gif?v={$REV}" alt="" width="32" height="32"><span>{$LNG.tech.$element}</span></button>
		</div>
		{/if}
		{if $sections}
		<div class="sim-sections">
			{foreach $sections as $section=>$keys}
			<fieldset class="sim-section"><legend>{$labels.$section}</legend>
				{foreach $keys as $key}{include file="shared.simulators.field.tpl"}{/foreach}
			</fieldset>
			{/foreach}
		</div>
		{if !$live}<div class="sim-fields"><button class="btn primary" name="calculate" value="1">{$labels.calculate}</button></div>{/if}
		{else}
		<div class="sim-fields">
			{foreach $fields as $key=>$unused}{include file="shared.simulators.field.tpl"}{/foreach}
			{if !$live}<button class="btn primary" name="calculate" value="1">{$labels.calculate}</button>{/if}
		</div>
		{/if}
		{if $spyNote}<div class="sim-note">{$spyNote}</div>{/if}
		{if $live}<div class="sim-note" data-invalid hidden>{$labels.invalid}</div>
		{elseif $submitted && !$result && !$rows && !$mailRows}<div class="sim-note">{$labels.invalid}</div>{/if}
		{if $result}<div class="cards">
			{foreach $result as $key=>$value}<div class="card"><h4>{if isset($labels.$key)}{$labels.$key}{else}{$LNG.tech.$key}{/if}</h4><div class="big" data-result="{$key}">{$value}</div></div>{/foreach}
		</div>{/if}
		{if $strike}
		<div class="sim-scroll"><table><thead><tr><th>{$labels.defense}</th><th>{$labels.present}</th><th>{$labels.destroyed}</th><th>{$labels.left}</th></tr></thead>
			<tbody>{foreach $strike as $id=>$row}<tr><td>{$LNG.tech.$id}</td><td>{$row.present|number}</td><td>{$row.destroyed|number}</td><td>{($row.present - $row.destroyed)|number}</td></tr>{/foreach}</tbody>
		</table></div>
		{/if}
		{if $mailRows}
		<div class="sim-scroll"><table><thead><tr><th>{$labels.level}</th><th>{$labels.mailDm}</th><th title="{$labels.mailNightsTip}">{$labels.mailNights}</th></tr></thead>
			<tbody>{foreach $mailRows as $level=>$row}<tr><td>{$level|number}</td><td>{$row.dm|number}</td><td>{$row.nights|number}</td></tr>{/foreach}</tbody>
		</table></div>
		{/if}
		{if $rows}
		<div class="sim-scroll"><table><thead><tr><th>{if $batch}{$labels.quantity}{else}{$labels.level}{/if}</th>
			{foreach $columns as $id=>$unused}<th>{$LNG.tech.$id}</th>{/foreach}<th>{$labels.time}</th></tr></thead>
			<tbody>{foreach $rows as $level=>$row}<tr>
				<td>{if $level === 'total'}{$labels.total}{else}{$level|number}{/if}</td>
				{foreach $columns as $id=>$unused}<td>{$row.price.$id|default:0|number}</td>{/foreach}<td>{$row.time}</td>
			</tr>{/foreach}</tbody>
		</table></div>
		{/if}
		{if $tool == 'payback'}
		<div class="sim-scroll" data-table="payback"><table><thead><tr><th>{$labels.build}</th><th>{$labels.level}</th><th>{$labels.price}</th><th>{$LNG.tech.911}</th><th>{$labels.gain}</th><th>{$labels.refund}</th></tr></thead><tbody></tbody></table></div>
		{elseif $tool == 'production'}
		<div class="sim-scroll" data-table="colonies"><table><thead><tr><th>{$labels.position}</th><th>{$labels.planetfields}</th><th>{$labels.temp}</th><th>{$labels.posbonus}</th><th>{$labels.satyield}</th></tr></thead><tbody></tbody></table></div>
		{/if}
		<div class="sim-units">
		{foreach $units as $id=>$n}
			<label><img src="{$dpath}gebaeude/{$id}.gif?v={$REV}" alt="">{$LNG.tech.$id}
				<input type="number" name="u{$id}" min="0" value="{$n}">
			</label>
		{/foreach}
		</div>
	</form>
	{if $live}
	<script type="application/json" id="sim-tool-data">{$model nofilter}</script>
	<script src="scripts/game/simulators.js?v={$REV}" defer></script>
	{/if}
	{/if}
</section>
{/block}
