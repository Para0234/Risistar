<strong class="hall-units{if $row.compact} hall-tip{/if}">
	{if $row.compact}
	<button type="button" aria-describedby="hall-{$row.rid}-units">{$row.compact.value} <span class="hall-unit" data-unit="{$row.compact.unit}">{$LNG.short_unit[$row.compact.unit]|default:$row.compact.unit}</span></button>
	<span class="hall-popup" id="hall-{$row.rid}-units" role="tooltip">{$row.exact}</span>
	{else}
	{$row.exact}
	{/if}
</strong>
