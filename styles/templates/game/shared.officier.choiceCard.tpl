{* One card of an exclusive choice (class abilities, or another exclusive officer group): header above artwork, single unified bonus box filling card height, aligned footer. *}
<div class="build-card officer-card ability-build-card is-{$Element.status}">
	<div class="officer-card-band">
		<a class="ability-card-title" href="#" onclick="return Dialog.info({$ID})" title="{$cardTitle|escape:'html'}">{$cardTitle}</a>
		<span class="build-card-sub{if $Element.status == 'selected'} is-selected{/if}">{$Element.level}/{$Element.maxLevel}</span>
	</div>
	<div class="build-card-art officer-card-art" onclick="return Dialog.info({$ID})">
		<img class="officer-card-img" src="{$dpath}gebaeude/{$ID}.jpg?v={$REV}" alt="" loading="lazy" width="256" height="192">
	</div>
	<div class="build-card-meta">
		{if $Element.maxLevel > 0 && $Element.maxLevel <= 10}
		<ol class="ability-track" aria-label="{$LNG.of_progress|default:'Progression'} {$Element.level}/{$Element.maxLevel}">
			{for $trackLevel=1 to $Element.maxLevel}
			<li class="ability-track-pip{if $trackLevel <= $Element.level} is-done{/if}{if isset($Element.milestones[$trackLevel])} is-major{/if}">{$trackLevel}</li>
			{/for}
		</ol>
		{/if}
		{if !empty($Element.elementBonus) || !empty($Element.extraBonuses) || !empty($Element.milestones)}
		<div class="ability-bonus-block">
			{if !empty($Element.elementBonus) || !empty($Element.extraBonuses)}
			<span class="ability-block-label">{$LNG.of_per_level|default:'Par niveau'}</span>
			<ul class="ability-card-bonuses officier-card-bonuses">
				{foreach $Element.elementBonus as $BonusName => $Bonus}
				<li>{if $Bonus[0] < 0}-{else}+{/if}{if $Bonus[1] == 0}{abs($Bonus[0] * 100)} %{else}{floatval($Bonus[0])}{/if} {$LNG.bonus.$BonusName}</li>
				{/foreach}
				{foreach $Element.extraBonuses as $ExtraBonus}
				<li>{$ExtraBonus}</li>
				{/foreach}
			</ul>
			{/if}
			{if !empty($Element.milestones)}
			<ul class="ability-milestones{if !empty($Element.elementBonus) || !empty($Element.extraBonuses)} has-sep{/if}{if count($Element.milestones) > 2} is-compact{/if}">
				{foreach $Element.milestones as $milestoneLevel => $labels}
				<li class="ability-milestone{if $milestoneLevel <= $Element.level} is-done{/if}"><span class="ability-milestone-lvl">{if $milestoneLevel <= $Element.level}✓ {/if}{$LNG.bd_lvl_short|default:'Nv'} {$milestoneLevel}</span> <span>{foreach $labels as $label}{$label}{if !$label@last}, {/if}{/foreach}</span></li>
				{/foreach}
			</ul>
			{/if}
		</div>
		{/if}
		{if !empty($Element.missingReqs) && $Element.status != 'locked'}
		<ul class="officer-reqs" aria-label="{$LNG.tt_requirements|default:'Requis'}">
			{foreach $Element.missingReqs as $reqId => $req}<li class="officer-req is-missing">{$LNG.tech.{$reqId}} <span class="officer-req-lvl">{$req.own}/{$req.need}</span></li>{/foreach}
		</ul>
		{/if}
	</div>
	<div class="build-card-action officer-card-action">
		{if $Element.status != 'locked' && $Element.level < $Element.maxLevel}
		<div class="build-card-costs">{foreach $Element.costResources as $RessID => $RessAmount}<span class="officer-cost{if $Element.costOverflow[$RessID] != 0} is-short{/if}"><b>{$RessAmount|number}</b> <img src="{$dpath}images/{$RessID}.png?v={$REV}" alt="{$LNG.tech.{$RessID}}" title="{$LNG.tech.{$RessID}}" width="16" height="16"></span>{/foreach}</div>
		{/if}
	{if $Element.status == 'locked'}
		<span class="officer-state is-locked">{$LNG.of_ability_locked|default:'Verrouillée'}</span>
	{elseif $Element.maxLevel <= $Element.level}
		<span class="officer-state is-max">{$LNG.bd_maxlevel}</span>
	{elseif $Element.buyable}
		<form action="{$officierFormAction|default:'game.php?page=officier'}" method="post" class="officer-form"{if $Element.level == 0 && !empty($Element.confirmMessage)} data-rs-confirm="{$Element.confirmMessage|escape:'html'}" data-rs-confirm-label="{$LNG.of_ability_choose|default:'Choisir'|escape:'html'}"{/if}>
			<input type="hidden" name="id" value="{$ID}">
			<button type="submit" class="officer-btn">{if $Element.level > 0}{$LNG.of_ability_upgrade|default:'Améliorer'}{else}{$LNG.of_ability_choose|default:'Choisir'}{/if}</button>
		</form>
	{else}
		<span class="officer-state is-short">{if $Element.level > 0}{$LNG.of_ability_upgrade|default:'Améliorer'}{else}{$LNG.of_ability_choose|default:'Choisir'}{/if}</span>
	{/if}
	</div>
</div>
