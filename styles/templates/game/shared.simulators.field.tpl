{* One field of a calculator: $key, with $fields, $labels, $limits, $units, $primary and $speed from the page. *}
{if $key === 'speed'}
	{* same slider as the fleet page: 5 %, then 10 % to 100 % *}
	{$index = ($speed < 10) ? 0 : round($speed / 10)}
	<label>{$labels.speed}
		<span class="fleet-speed-slider" style="--speed: {$index / 10}">
			<input type="hidden" name="speed" value="{$speed}">
			<input type="range" class="fleet-speed-range" min="0" max="10" step="1" value="{$index}" aria-label="{$labels.speed}" aria-valuetext="{$speed} %"
				oninput="var p = this.value == 0 ? 5 : this.value * 10; this.form.speed.value = p; this.nextElementSibling.textContent = p + ' %'; this.setAttribute('aria-valuetext', p + ' %'); this.parentNode.style.setProperty('--speed', this.value / 10);">
			<span class="fleet-speed-value">{$speed} %</span>
		</span>
	</label>
{elseif $key === 'rates'}
	{* amounts of equal worth, metal first *}
	<div class="sim-rates">{foreach [901, 902, 903] as $id}<label>{if !$id@first}<span>=</span>{/if}<input name="{$id}" value="{$fields.$id|escape}" required type="number" min="0" step="any" aria-label="{$LNG.tech.$id}">{$LNG.tech.$id}</label>{/foreach}</div>
{elseif $key === 'primary'}
	<label>{$labels.primary}
		<select name="primary">{foreach $units as $id=>$n}<option value="{$id}"{if $id == $primary} selected{/if}>{$LNG.tech.$id}</option>{/foreach}</select>
	</label>
{elseif $key === 'coords'}
	<label>{$labels.coords}
		<span class="sim-when">
			<input name="coords" value="{$fields.coords|escape}" placeholder="1:33:7" aria-label="{$labels.coords}">
			<input type="hidden" name="loadspy" value="">
			<button type="button" class="btn" title="{$LNG.bs_page.loadSpy}" onclick="this.form.loadspy.value = 1; this.form.requestSubmit();">{$labels.load}</button>
		</span>
	</label>
{elseif $key === 'arrival'}
	<label class="sim-optional">
		<span><input type="checkbox" name="arrivalon" value="1"{if $arrivalOn} checked{/if} onchange="var f = this.form; f.arrivaldate.disabled = f.arrivaltime.disabled = !this.checked; if (this.checked) f.arrivaltime.focus();">
			<select name="arrivalmode" aria-label="{$labels.arrival}" onchange="var c = this.form.arrivalon; if (!c.checked) { c.checked = true; c.onchange(); }">
				{foreach ['arrival', 'departure'] as $mode}<option value="{$mode}"{if $fields.arrivalmode === $mode} selected{/if}>{$k = $mode|cat:'hint'}{$labels.$k}</option>{/foreach}
			</select></span>
		<span class="sim-when">
			<input name="arrivaldate" value="{$fields.arrivaldate|escape}" placeholder="{$labels.datehint}" inputmode="numeric" aria-label="{$labels.datehint}"{if !$arrivalOn} disabled{/if}>
			<input name="arrivaltime" value="{$fields.arrivaltime|escape}" placeholder="{$labels.timehint}" inputmode="numeric" aria-label="{$labels.timehint}"{if !$arrivalOn} disabled{/if}>
		</span>
	</label>
{else}
	{$value = $fields.$key}
	<label>{if isset($tips.$key)}<span class="tooltip" data-tooltip-content="{$tips.$key|escape}">{$labels.$key}</span>{elseif isset($labels.$key)}{$labels.$key}{else}{$LNG.tech.$key}{/if}
		{* $limits of the page, when set for the key, replace the default bounds *}
		<input name="{$key}" value="{$value|escape}" {if $key === 'origin' || $key === 'target'}required placeholder="1:33:7"{elseif isset($limits.$key)}required type="number"{foreach $limits.$key as $attribute=>$bound} {$attribute}="{$bound}"{/foreach}{else}required type="number" min="0"{if $key === 'fuelbonus'} max="100"{/if}{if $key === 'flybonus' || $key === 'fuelbonus' || $key === 'timebonus'} step="0.1"{/if}{/if}>
	</label>
{/if}
