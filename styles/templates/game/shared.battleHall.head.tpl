{* Column titles; date and units sort the list, newest or biggest first. *}
<div class="hall-row hall-head">
	<span class="hall-rank" aria-hidden="true">{$LNG.tkb_platz|escape}</span>
	<span class="hall-fight" aria-hidden="true">{$LNG.hall_fight|escape}</span>
	{foreach ['date' => 'hall-when', 'units' => 'hall-units'] as $key => $class}
	<a class="{$class} hall-sort{if $order == $key} is-desc{/if}" href="{$sortLinks.$key|escape}"{if $order == $key} aria-current="true"{/if}>{if $key == 'date'}{$LNG.hall_when|escape}{else}{$LNG.hall_units|escape}{/if}</a>
	{/foreach}
</div>
