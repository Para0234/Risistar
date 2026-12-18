{* One officer card: header above portrait, bonuses, prerequisites (green when met, red when missing), aligned cost + recruit button. *}
{assign var=cardStatus value=$Element.status|default:''}
{if $cardStatus == ''}{if $Element.maxLevel <= $Element.level}{assign var=cardStatus value='maxed'}{elseif $Element.buyable}{assign var=cardStatus value='available'}{else}{assign var=cardStatus value='expensive'}{/if}{/if}
<div class="build-card officer-card is-{$cardStatus}" id="officer-{$ID}">
	<div class="officer-card-band">
		<a class="officer-card-name" href="#" onclick="return Dialog.info({$ID})">{$LNG.tech.{$ID}}</a>
		<span class="build-card-sub"><span class="build-card-sub-full">{$LNG.bd_lvl_short|default:'Nv'}</span><span class="build-card-sub-short">{$LNG.bd_lvl_short|default:'Nv'}</span> {$Element.level}{if $Element.maxLevel != 255}/{$Element.maxLevel}{/if}</span>
	</div>
	<div class="build-card-art officer-card-art" onclick="return Dialog.info({$ID})">
		<img class="officer-card-img" src="{$dpath}gebaeude/{$ID}.jpg?v={$REV}" alt="" loading="lazy" width="172" height="172">
	</div>
	<div class="build-card-meta">
		{if !empty($Element.elementBonus)}
		<ul class="ability-card-bonuses officier-card-bonuses">
			{foreach $Element.elementBonus as $BonusName => $Bonus}
			<li>{if $Bonus[0] < 0}-{else}+{/if}{if $Bonus[1] == 0}{abs($Bonus[0] * 100)} %{else}{floatval($Bonus[0])}{/if} {$LNG.bonus.$BonusName}</li>
			{/foreach}
		</ul>
		{elseif !empty($LNG.shortDescription.{$ID})}
		<div class="officier-card-desc">{$LNG.shortDescription.{$ID}}</div>
		{/if}
		{if !empty($Element.rivals)}
		<p class="officer-exclusive">{$LNG.of_exclusive_with|default:'Exclusif avec'} {foreach $Element.rivals as $rivalId}{$LNG.tech.{$rivalId}}{if !$rivalId@last}, {/if}{/foreach}</p>
		{/if}
		{if !empty($Element.requirements)}
		<ul class="officer-reqs" aria-label="{$LNG.tt_requirements|default:'Requis'}">
			{foreach $Element.requirements as $reqId => $req}<li class="officer-req {if $req.met}is-met{else}is-missing{/if}">{$LNG.tech.{$reqId}} <span class="officer-req-lvl">{$req.own}/{$req.need}</span></li>{/foreach}
		</ul>
		{/if}
	</div>
	<div class="build-card-action officer-card-action">
		{if $cardStatus != 'maxed' && $cardStatus != 'locked'}
		<div class="build-card-costs">{foreach $Element.costResources as $RessID => $RessAmount}<span class="officer-cost{if $Element.costOverflow[$RessID] != 0} is-short{/if}"><b>{$RessAmount|number}</b> <img src="{$dpath}images/{$RessID}.png?v={$REV}" alt="{$LNG.tech.{$RessID}}" title="{$LNG.tech.{$RessID}}" width="16" height="16"></span>{/foreach}</div>
		{/if}
	{if $cardStatus == 'locked'}
		<span class="officer-state is-locked">{$LNG.of_locked_by|default:'Verrouillé par'} {$LNG.tech.{$Element.lockedBy}}</span>
	{elseif $cardStatus == 'maxed'}
		<span class="officer-state is-max">{$LNG.bd_maxlevel}</span>
	{elseif $cardStatus == 'available'}
		<form action="{$officierFormAction|default:'game.php?page=officier'}" method="post" class="officer-form"{if $Element.level == 0 && !empty($Element.confirmMessage)} data-rs-confirm="{$Element.confirmMessage|escape:'html'}" data-rs-confirm-label="{$LNG.of_recruit|escape:'html'}"{/if}>
			<input type="hidden" name="id" value="{$ID}">
			<button type="submit" class="officer-btn">{$LNG.of_recruit}</button>
		</form>
	{elseif $cardStatus == 'blocked'}
		<span class="officer-state is-blocked">{$LNG.of_reqs_missing|default:'Prérequis manquants'}</span>
	{else}
		<span class="officer-state is-short">{$LNG.of_recruit}</span>
	{/if}
	</div>
</div>
