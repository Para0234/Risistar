{* One fight: every player of both sides (several names: a group fight), the winning side in colour, then the badges. Needs $row. *}
{$sideA = 'is-draw'}{$sideD = 'is-draw'}
{if $row.result == 'a'}{$sideA = 'is-win'}{$sideD = 'is-loss'}{elseif $row.result == 'r'}{$sideA = 'is-loss'}{$sideD = 'is-win'}{/if}
<span class="hall-sides">
	{foreach ['attackers' => $sideA, 'defenders' => $sideD] as $side => $state}
	<span class="hall-side {$state}">
		{if $state == 'is-win'}<span class="hall-sr">{$LNG.hall_winner|escape} </span>{/if}
		{foreach $row.$side as $person}<span class="hall-name">{$person.name|escape}</span>{if !$person@last}<span class="hall-and">&amp;</span>{/if}{foreachelse}<span class="hall-name">?</span>{/foreach}
	</span>
	{if $side == 'attackers'}<span class="hall-vs">VS</span>{/if}
	{/foreach}
</span>
{if $row.result == 'w' || $row.moon || $row.lair || $row.expedition}
<span class="hall-badges">
	{if $row.result == 'w'}<span class="hall-badge">{$LNG.hall_draw|escape}</span>{/if}
	{if $row.moon == 2}<span class="hall-badge">{$LNG.hall_moon_destroyed|escape}</span>{elseif $row.moon == 1}<span class="hall-badge">{$LNG.hall_moon_saved|escape}</span>{/if}
	{if $row.lair}<span class="hall-badge">{$LNG.hall_lair|escape}</span>{elseif $row.expedition}<span class="hall-badge">{$LNG.hall_expedition|escape}</span>{/if}
</span>
{/if}
