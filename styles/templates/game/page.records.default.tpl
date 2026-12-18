{block name="title" prepend}{$LNG.lm_records}{/block}
{block name="content"}
<link rel="stylesheet" href="./styles/resource/css/ingame/responsive-records.css?v={$REV}">
<div class="records-page">
	<div class="records-tabs" role="group" aria-label="{$LNG.lm_records|escape}">
		<span class="records-date" title="{$LNG.rec_last_update_on|escape}">{$update|escape}</span>
		{foreach $sections as $key => $section}
		<input class="records-choice" type="radio" name="records-category" id="records-{$key}" aria-controls="records-list-{$key}" {if $section@first}checked{/if}>
		<label for="records-{$key}" class="records-tab nav-{$key}">{$section.title|escape}</label>
		<div id="records-list-{$key}" class="records-list">
			{foreach $section.columns as $column}
			<div class="records-column">
				<div class="records-row records-head">
					<span>{if $key == 'records'}{$LNG.in_name|escape}{else}{$section.title|escape}{/if}</span>
					<span class="records-holders">{$LNG.rec_holders|default:$LNG.rec_players|escape}</span>
					<span>{$section.unit|escape}</span>
				</div>
				{foreach $column as $id}
				<div class="records-row{if !empty($records[$id].mine)} is-mine{/if}">
					<a href="#" onclick="return Dialog.info({$id})" class="records-item">
						<img alt="" src="{$dpath}gebaeude/{$id}.gif?v={$REV}" loading="lazy" width="28" height="28">
						{$LNG.tech.{$id}|escape}
					</a>
					{if isset($records[$id])}
					{if !empty($records[$id].names)}
					<span class="records-holders records-people records-tip">
						<button type="button" aria-describedby="holders-{$id}">{$records[$id].holders|number}</button>
						<span class="records-names records-popup" id="holders-{$id}" role="tooltip">
							{foreach $records[$id].names as $holder}<span>{$holder|escape:'html'}</span>{/foreach}
						</span>
					</span>
					{else}
					<span class="records-holders">{$records[$id].holders|number}</span>
					{/if}
					{if !empty($records[$id].compact)}
					{$count = $records[$id].compact}
					<strong class="records-tip records-count">
						<button type="button" aria-describedby="exact-{$key}-{$id}">{$count.value} <span class="records-unit" data-unit="{$count.unit}">{$LNG.short_unit[$count.unit]|default:$count.unit}</span></button>
						<span class="records-popup" id="exact-{$key}-{$id}" role="tooltip">{$count.exact}</span>
					</strong>
					{else}
					<strong>{if $key == 'records' && $id < 200}<small>{$LNG.rec_level|escape} </small>{/if}{$records[$id].level|number}</strong>
					{/if}
					{else}
					<span class="records-holders">—</span>
					<span class="records-none">—</span>
					{/if}
				</div>
				{/foreach}
			</div>
			{/foreach}
		</div>
		{/foreach}
	</div>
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
		const tip = holder.querySelector('.records-popup');
		const rect = holder.getBoundingClientRect();
		const top = Math.max(6, Math.min(rect.top, window.innerHeight - tip.offsetHeight - 6));
		tip.style.top = (top - rect.top) + 'px';
	}
	document.querySelectorAll('.records-tip').forEach(holder => {
		const button = holder.querySelector('button');
		holder.addEventListener('pointerenter', e => {
			if (e.pointerType === 'mouse') show(holder);
		});
		holder.addEventListener('pointerleave', e => {
			if (e.pointerType === 'mouse' && active === holder) close();
		});
		button.addEventListener('focus', () => show(holder));
		button.addEventListener('click', () => {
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
