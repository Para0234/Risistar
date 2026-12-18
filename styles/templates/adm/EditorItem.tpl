<article class="ed-item" data-element="{$number}">
	<img alt="" width="58" height="58" src="./styles/theme/gow/{if $number >= 900}images/{$number}.gif{else}gebaeude/{$number}.{if $number >= 600 && $number < 700 && $number != 651}jpg{else}gif{/if}{/if}">
	<div><label for="ed-{$number}">{$LNG.tech.{$number}|escape}</label>
		<output>{$current|default:'—'}</output>
	</div>
	<div class="ed-step">
		<button type="button" data-step="-1" aria-label="Diminuer · {$LNG.tech.{$number}|escape}">−</button>
		<input id="ed-{$number}" type="text" inputmode="decimal" name="{$field|escape}" value="{$amount|escape}">
		<button type="button" data-step="1" aria-label="Augmenter · {$LNG.tech.{$number}|escape}">+</button>
	</div>
</article>
