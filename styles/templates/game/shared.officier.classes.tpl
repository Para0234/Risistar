{* Classes page: the active special class (Corsaire) and the three groups of class abilities. *}
{if !empty($specialClasses)}
	<section class="officier-section" data-section="class">
		<div class="officier-section-head">
			<h2 class="officier-section-title">{$LNG.of_special_classes|default:'Classe active'}</h2>
			<button type="button" class="officier-section-toggle" aria-expanded="true" aria-controls="officier-sec-class" title="{$LNG.of_section_toggle|default:'Replier ou déplier'}"><span class="officier-section-chevron" aria-hidden="true"></span></button>
		</div>
		<div class="officier-section-body" id="officier-sec-class">
		<div class="special-class-grid">
		{foreach $specialClasses as $ID => $Element}
			<article class="ability-card is-selected special-class-card">
				<div class="ability-card-top">
					<a class="ability-card-thumb" href="#" onclick="return Dialog.info({$ID})">
						<img src="{$dpath}gebaeude/{$ID}.jpg?v={$REV}" alt="{$LNG.tech.{$ID}|escape:'html'}">
					</a>
					<div class="ability-card-heading">
						<a class="ability-card-title" href="#" onclick="return Dialog.info({$ID})">{$LNG.tech.{$ID}}</a>
						<span class="ability-card-badge is-selected">{$LNG.of_active|default:'Actif'}</span>
					</div>
				</div>
				<div class="ability-card-desc">{$LNG.shortDescription.{$ID}}</div>
				{if !empty($Element.elementBonus)}
				<ul class="ability-card-bonuses">
					{foreach $Element.elementBonus as $BonusName => $Bonus}
					<li>{if $Bonus[0] < 0}-{else}+{/if}{if $Bonus[1] == 0}{abs($Bonus[0] * 100)}%{else}{floatval($Bonus[0])}{/if} {$LNG.bonus.$BonusName}</li>
					{/foreach}
				</ul>
				{/if}
			</article>
		{/foreach}
		</div>
		</div>
	</section>
{/if}

{if !empty($abilityGroups)}
	<section class="officier-section" data-section="abilities">
		<div class="officier-section-head">
			<div>
				<h2 class="officier-section-title">{$LNG.of_abilities_title|default:'Capacités de classe'}</h2>
				<p class="officier-section-sub">{$LNG.of_abilities_subtitle|default:'Une capacité par groupe (verrouille les deux autres) · 5 niveaux (100 à 500 MN).'}</p>
			</div>
			<button type="button" class="officier-section-toggle" aria-expanded="true" aria-controls="officier-sec-abilities" title="{$LNG.of_section_toggle|default:'Replier ou déplier'}"><span class="officier-section-chevron" aria-hidden="true"></span></button>
		</div>
		<div class="officier-section-body" id="officier-sec-abilities">
		{foreach $abilityGroups as $group}
		<div class="ability-group{if $group.chosenId} is-chosen{/if}">
			<div class="ability-group-head">
				<div class="ability-group-titlewrap">
					{if !empty($group.title)}<span class="ability-group-title">{$group.title}</span>{/if}
					{if !empty($group.priceLadder)}
					<ol class="ability-ladder" aria-label="{$LNG.of_ladder_label|default:'Coût de chaque niveau'}">
						{foreach $group.priceLadder as $ladderLevel => $price}
						<li class="ability-ladder-step{if $ladderLevel <= $group.chosenLevel} is-paid{elseif $ladderLevel == $group.chosenLevel + 1} is-next{/if}"><span class="ability-ladder-lvl">{$LNG.bd_lvl_short|default:'Nv'} {$ladderLevel}</span> {$price|number}</li>
						{/foreach}
					</ol>
					{/if}
				</div>
				{if $group.chosenId}
				<span class="ability-group-pill is-chosen">{$LNG.of_ability_chosen|default:'Choisie'} : {$group.chosenTitle|default:$LNG.tech.{$group.chosenId}} ({$group.chosenLevel}/{$group.chosenMaxLevel})</span>
				{else}
				<span class="ability-group-pill">{$LNG.of_ability_to_choose|default:'À choisir'}</span>
				{/if}
			</div>

			<div class="officer-grid ability-group-grid">
			{foreach $group.items as $ID => $Element}
				{include file="shared.officier.choiceCard.tpl" cardTitle=$Element.cardTitle|default:$LNG.tech.$ID}
			{/foreach}
			</div>
		</div>
		{/foreach}
		</div>
	</section>
{/if}

{if $officierView == 'classes' && empty($specialClasses) && empty($abilityGroups)}
	<p class="officier-empty">{$LNG.of_classes_empty|default:'Aucune capacité de classe n’est disponible pour le moment.'}</p>
{/if}
