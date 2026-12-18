{block name="title" prepend}{$LNG.lm_topkb}{/block}
{block name="content"}
<link rel="stylesheet" href="./styles/resource/css/ingame/responsive-hall.css?v={$REV}">
<div class="hall-page">
	<div class="hall-bar">
		{foreach $lists as $key}
		<a class="hall-switch{if $key == $list} is-active{/if}" href="game.php?page=battleHall&amp;list={$key}"{if $key == $list} aria-current="page"{/if}>{$LNG["hall_list_{$key}"]|escape}</a>
		{/foreach}
		<span class="hall-delay">{$delayHours|string_format:$LNG.hall_delay|escape}</span>
	</div>
	{if empty($rows)}
	<p class="hall-empty">{$LNG.hall_empty|escape}</p>
	{else}
	{* The ranking opens on a podium of the three biggest fights; any other sort is a plain list. *}
	{if $ranking}
	<div class="hall-podium">
		{foreach $rows as $row}
		{if $row@iteration > 3}{break}{/if}
		<article class="hall-card{if $row.mine} is-mine{/if}" data-rank="{$row@iteration}">
			<a class="hall-link" href="game.php?page=raport&amp;mode=battlehall&amp;raport={$row.rid}" target="_blank" rel="noopener" aria-label="{$LNG.hall_report|escape}"></a>
			<header class="hall-card-head">
				<span class="hall-rank">{include file="shared.battleHall.crest.tpl"}<span>{$row@iteration}</span></span>
				{include file="shared.battleHall.when.tpl"}
			</header>
			<div class="hall-card-units">
				{include file="shared.battleHall.units.tpl"}
				<span class="hall-card-label">{$LNG.hall_units|escape}</span>
			</div>
			<div class="hall-fight">{include file="shared.battleHall.fight.tpl"}</div>
		</article>
		{/foreach}
	</div>
	{if ($rows|@count) > 3}
	<div class="hall-list">
		{include file="shared.battleHall.head.tpl"}
		{foreach $rows as $row}
		{if $row@iteration > 3}{include file="shared.battleHall.row.tpl" rank=$row@iteration}{/if}
		{/foreach}
	</div>
	{/if}
	{else}
	<div class="hall-list">
		{include file="shared.battleHall.head.tpl"}
		{foreach $rows as $row}
		{include file="shared.battleHall.row.tpl" rank=$row@iteration}
		{/foreach}
	</div>
	{/if}
	{/if}
</div>
{/block}
{block name="script" append}
<script>
{literal}
document.addEventListener('DOMContentLoaded', function () {
	let active;
	function close() {
		if (active) active.classList.remove('is-open');
		active = null;
	}
	function show(holder) {
		close();
		active = holder;
		holder.classList.add('is-open');
	}
	document.querySelectorAll('.hall-tip').forEach(holder => {
		const button = holder.querySelector('button');
		holder.addEventListener('pointerenter', e => {
			if (e.pointerType === 'mouse') show(holder);
		});
		holder.addEventListener('pointerleave', e => {
			if (e.pointerType === 'mouse' && active === holder) close();
		});
		button.addEventListener('focus', () => show(holder));
		button.addEventListener('click', e => {
			e.preventDefault();
			button.focus();
			show(holder);
		});
		button.addEventListener('blur', () => {
			if (active === holder) close();
		});
	});
	document.addEventListener('keydown', e => {
		if (e.key === 'Escape') close();
	});
});
{/literal}
</script>
{/block}
