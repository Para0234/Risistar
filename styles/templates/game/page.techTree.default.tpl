{block name="title" prepend}{$LNG.lm_technology}{/block}
{block name="content"}
<link rel="stylesheet" href="./styles/resource/css/ingame/responsive-techtree.css?v={$REV}">
<div class="tt-page">
	<div class="tt-tabs" role="group" aria-label="{$LNG.lm_technology|escape}">
	{foreach $TechTreeList as $elementID => $requireList}
		{if !is_array($requireList)}
			{if !$requireList@first}
		</div>
			{/if}
		<input class="tt-choice" type="radio" name="tt-category" id="tt-tab-{$elementID}" aria-controls="tt-panel-{$elementID}"{if $requireList@first} checked{/if}>
		<label for="tt-tab-{$elementID}" class="tt-tab{if $requireList == 0} nav-buildings{elseif $requireList == 100} nav-research{elseif $requireList == 200} nav-shipyard{elseif $requireList == 400} nav-defense{elseif $requireList == 600} nav-officier{elseif $requireList == 699} nav-classes{else} tt-tab--plain{/if}">{$LNG.tech.$requireList|escape}</label>
		<div id="tt-panel-{$elementID}" class="tt-panel{if $requireList == 699} tt-panel--wide{/if}">
			<div class="tt-row tt-head">
				<span>{$LNG.tech.$requireList|escape}</span>
				<span>{if $requireList == 699}{$LNG.tt_effects|default:'Effets'|escape}{else}{$LNG.tt_requirements|default:'Prérequis'|escape}{/if}</span>
			</div>
		{else}
			{if isset($TechTreeClass[$elementID])}<div class="tt-class">{$TechTreeClass[$elementID]|escape}</div>{/if}
			<div class="tt-row">
				<a href="#" onclick="return Dialog.info({$elementID})" class="tt-item">
					<span class="tt-thumb"><img src="{$dpath}gebaeude/{$elementID}.{if $elementID >= 600 && $elementID <= 699}jpg{else}gif{/if}?v={$REV}" alt="" loading="lazy"></span>
					<span class="tt-item-name">{$LNG.tech.$elementID|escape}</span>
				</a>
				<div class="tt-req">
				{if $requireList || !empty($TechTreeAny[$elementID])}
					{foreach $requireList as $requireID => $NeedLevel}
						<div class="tt-req-line"><a href="#" onclick="return Dialog.info({$requireID})" class="tt-req-link {if $NeedLevel.own < $NeedLevel.count}is-missing{else}is-met{/if}">{$LNG.tech.$requireID|escape} <span class="tt-req-lvl">({$LNG.tt_lvl} {min($NeedLevel.count, $NeedLevel.own)}/{$NeedLevel.count})</span></a></div>
					{/foreach}
					{if !empty($TechTreeAny[$elementID])}
						{foreach $TechTreeAny[$elementID] as $alternatives}
						<div class="tt-req-line">{foreach $alternatives as $requireID => $NeedLevel}<a href="#" onclick="return Dialog.info({$requireID})" class="tt-req-link {if $NeedLevel.own < $NeedLevel.count}is-missing{else}is-met{/if}">{$LNG.tech.$requireID|escape} <span class="tt-req-lvl">({$LNG.tt_lvl} {min($NeedLevel.count, $NeedLevel.own)}/{$NeedLevel.count})</span></a>{if !$NeedLevel@last} <span class="tt-or">{$LNG.tt_or}</span> {/if}{/foreach}</div>
						{/foreach}
					{/if}
				{elseif isset($TechTreeBonus[$elementID])}
					<div class="tt-bonus-list">
						{foreach $TechTreeBonus[$elementID] as $BonusName => $Bonus}<span class="tt-bonus">{if $Bonus[0] < 0}-{else}+{/if}{if $Bonus[1] == 0}{abs($Bonus[0] * 100)}%{else}{floatval(abs($Bonus[0]))}{/if} {$LNG.bonus.$BonusName}</span>{/foreach}
						{if isset($LNG.tt_effect.$elementID)}<span class="tt-bonus">{$LNG.tt_effect.$elementID}</span>{/if}
					</div>
				{elseif isset($LNG.tt_effect.$elementID)}
					<div class="tt-bonus-list"><span class="tt-bonus">{$LNG.tt_effect.$elementID}</span></div>
				{else}
					<span class="tt-none">—</span>
				{/if}
				</div>
			</div>
		{/if}
	{/foreach}
	{if !empty($TechTreeList)}
		</div>
	{/if}
	</div>
</div>
{/block}
