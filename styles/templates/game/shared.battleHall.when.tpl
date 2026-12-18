<span class="hall-when hall-tip">
	<button type="button" aria-describedby="hall-{$row.rid}-date">{if $row.ago.unit == 'h'}{$row.ago.value|string_format:$LNG.hall_ago_hours|escape}{else}{$row.ago.value|string_format:$LNG.hall_ago_days|escape}{/if}</button>
	<span class="hall-popup" id="hall-{$row.rid}-date" role="tooltip">{$row.date|escape}</span>
</span>
