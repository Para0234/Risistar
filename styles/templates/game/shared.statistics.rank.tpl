<td class="stats-rank">
	<a class="tooltip" data-tooltip-content="{if !empty($RangeInfo.role)}{$RangeInfo.role|escape}{elseif $RangeInfo.ranking == 0}<span style='color:#87CEEB'>*</span>{elseif $RangeInfo.ranking < 0}<span style='color:#ff8a96'>{$RangeInfo.ranking}</span>{else}<span style='color:#8be29a'>+{$RangeInfo.ranking}</span>{/if}">
		{if empty($RangeInfo.role) && $RangeInfo.rank >= 1 && $RangeInfo.rank <= 3}
		<svg class="stats-crest" viewBox="0 0 32 28" aria-hidden="true">
			<path fill="currentColor" d="M5 5 16 1l11 4v12l-4 5-7 5-7-5-4-5z"/>
			<path fill="#fff" opacity=".48" d="m5 5 11-4 11 4-5 3H10z"/>
			<path fill="#000" opacity=".32" d="m5 17 11 5 11-5-4 5-7 5-7-5z"/>
			<path fill="#0b121b" d="m8 7 8-3 8 3v9l-3 4-5 3-5-3-3-4z"/>
			<path fill="currentColor" d="m0 8 4 2v4l-3-2zm1 6 3 2 3 5-5-3zm31-6-4 2v4l3-2zm-1 6-3 2-3 5 5-3z"/>
		</svg>
		{/if}
		<span>{$RangeInfo.rank}</span>
	</a>
</td>
