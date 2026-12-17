{* Officers page: dark matter and Boîte aux Lettres, the two-branch talent tree, the infinite officers, the temporary bonuses. *}
{if !empty($mailBox)}
	<section class="officier-wallet" aria-label="{$LNG.of_wallet_title|default:'Matière Noire et Boîte aux Lettres'}">
		<div class="officier-wallet-balance">
			<img src="{$dpath}images/921.png?v={$REV}" alt="" width="32" height="32">
			<div class="officier-wallet-figures">
				<span class="officier-wallet-label">{$LNG.of_wallet_balance|default:'Votre Matière Noire'}</span>
				<strong class="officier-wallet-amount">{$darkmatterBalance|number}</strong>
			</div>
		</div>
		<div class="officier-wallet-mail">
			<div class="officier-wallet-mail-head">
				<span class="officier-wallet-label">{$LNG.tech.135|default:'Boîte aux Lettres'} · {$LNG.bd_lvl_short|default:'Nv'} {$mailBox.level}</span>
				{if $mailBox.level > 0}<span class="officier-wallet-daily">{$LNG.of_mail_daily|default:'À 23 h, le facteur apporte'} <strong>{$mailBox.daily|number}</strong></span>{/if}
			</div>
			{if $mailBox.level > 0}{if $mailBox.gauge}
			<div class="officier-gauge" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{$mailBox.percent}" aria-label="{$LNG.of_mail_gauge|default:'Jauge du niveau suivant'}">
				<span class="officier-gauge-fill" style="width: {$mailBox.percent}%"></span>
				<span class="officier-gauge-value">{$mailBox.percent} %</span>
			</div>
			{/if}{else}
			<p class="officier-wallet-note">{$LNG.of_mail_none|default:'Construisez la Boîte aux Lettres sur votre planète mère : chaque soir à 23 h, votre Matière Noire est portée à 100 par niveau.'}</p>
			{/if}
		</div>
	</section>
{/if}

{if !empty($officerBranches) || !empty($standardOfficiers) || !empty($officierChoiceGroups)}
	<section class="officier-section" data-section="officers">
		<div class="officier-section-head">
			<div>
				<h2 class="officier-section-title">{if !empty($officerBranches)}{$LNG.of_tree_title|default:'Arbre des officiers'}{else}{$LNG.of_offi}{/if}</h2>
				{if !empty($officerBranches)}<p class="officier-section-sub">{$LNG.of_tree_subtitle|default:'Deux branches, un seul sommet.'}</p>{/if}
			</div>
			<button type="button" class="officier-section-toggle" aria-expanded="true" aria-controls="officier-sec-officers" title="{$LNG.of_section_toggle|default:'Replier ou déplier'}"><span class="officier-section-chevron" aria-hidden="true"></span></button>
		</div>
		<div class="officier-section-body" id="officier-sec-officers">
		{if !empty($officerBranches)}
			<div class="officer-tabs" role="tablist" aria-label="{$LNG.of_tree_title|default:'Arbre des officiers'}">
			{foreach $officerBranches as $key => $branch}
				<button type="button" class="ability-group-pill officer-tab officer-tab-{$key}{if $key == $activeBranch} is-active{/if}" role="tab" id="officer-tab-{$key}" aria-controls="officer-panel-{$key}" aria-selected="{if $key == $activeBranch}true{else}false{/if}" tabindex="{if $key == $activeBranch}0{else}-1{/if}" data-branch="{$key}">
					<span class="officer-tab-name">{$branch.title}</span>
					{if $branch.apexOwned}<span class="officer-tab-owned">✓</span>{/if}
				</button>
			{/foreach}
			</div>
			{$romanTiers = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X']}
			{foreach $officerBranches as $key => $branch}
			<div class="officer-branch officer-branch-{$key}" role="tabpanel" id="officer-panel-{$key}" aria-labelledby="officer-tab-{$key}" tabindex="0"{if $key != $activeBranch} hidden{/if}>
				{foreach $branch.tiers as $tier => $cards}
				<div class="officer-tier{if $branch.apex && isset($cards[$branch.apex])} is-apex{/if}">
					<div class="officer-tier-label">{if $branch.apex && isset($cards[$branch.apex])}{$LNG.of_tier_apex|default:'Sommet'}{else}{$LNG.of_tier|default:'Palier'} {$romanTiers[$tier]|default:$tier}{/if}</div>
					<div class="officer-grid">
					{foreach $cards as $ID => $Element}
						{include file="shared.officier.officerCard.tpl"}
					{/foreach}
					</div>
				</div>
				{/foreach}
			</div>
			{/foreach}
			<noscript><style>.officer-branch[hidden] { display: flex; }</style></noscript>
		{/if}

		{foreach $officierChoiceGroups as $group}
		<div class="ability-group ability-group-officier{if $group.chosenId} is-chosen{/if}">
			<div class="ability-group-head">
				<div class="ability-group-titlewrap">
					<span class="ability-group-title">{$LNG.of_ability_exclusive|default:'Choix exclusif'}</span>
					<span class="ability-group-rule">1 choix parmi {$group.count}</span>
				</div>
				{if $group.chosenId}
				<span class="ability-group-pill is-chosen">{$LNG.of_ability_chosen|default:'Choisie'} : {$LNG.tech.{$group.chosenId}} ({$group.chosenLevel}/{$group.chosenMaxLevel})</span>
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

		{if !empty($standardOfficiers)}
			<div class="officer-others">
				{if !empty($officerBranches)}<h3 class="officer-others-title">{$LNG.of_others|default:'Autres officiers'}</h3>{/if}
				<div class="officer-grid">
				{foreach $standardOfficiers as $ID => $Element}
					{include file="shared.officier.officerCard.tpl"}
				{/foreach}
				</div>
			</div>
		{/if}
		</div>
	</section>
{/if}

{if !empty($infiniteOfficers)}
	<section class="officier-section officer-infinite" data-section="infinite">
		<div class="officier-section-head">
			<div>
				<h2 class="officier-section-title">{$LNG.of_infinite_title|default:'Officiers infinis'}</h2>
				<p class="officier-section-sub">{$LNG.of_infinite_subtitle|default:'Sans niveau maximum.'}</p>
			</div>
			<button type="button" class="officier-section-toggle" aria-expanded="true" aria-controls="officier-sec-infinite" title="{$LNG.of_section_toggle|default:'Replier ou déplier'}"><span class="officier-section-chevron" aria-hidden="true"></span></button>
		</div>
		<div class="officier-section-body" id="officier-sec-infinite">
			<ul class="officer-infinite-facts">
				<li class="officer-fact {if $infinite.unlocked}is-met{else}is-missing{/if}">
					<span class="officer-fact-label">{$LNG.of_infinite_gate|default:'Prérequis'}</span>
					<strong>{foreach $infinite.gates as $gateId => $gateOwned}<span class="officer-gate{if $gateOwned} is-met{/if}">{$LNG.tech.{$gateId}}</span>{if !$gateOwned@last} {$LNG.of_or|default:'OU'} {/if}{/foreach}</strong>
				</li>
			</ul>
			<div class="officer-grid officer-infinite-grid">
			{foreach $infiniteOfficers as $ID => $Element}
				{include file="shared.officier.officerCard.tpl"}
			{/foreach}
			</div>
		</div>
	</section>
{/if}

{if !empty($darkmatterList)}
	<section class="officier-section" data-section="extras">
		<div class="officier-section-head">
			<h2 class="officier-section-title">{$LNG.of_dm_extras|default:'Bonus temporaires'}{if $isStaff} <span class="officier-module-status{if !$darkmatterOn} is-off{/if}">{if $darkmatterOn}{$LNG.of_module_on}{else}{$LNG.of_module_off}{/if}</span>{/if}</h2>
			<button type="button" class="officier-section-toggle" aria-expanded="true" aria-controls="officier-sec-extras" title="{$LNG.of_section_toggle|default:'Replier ou déplier'}"><span class="officier-section-chevron" aria-hidden="true"></span></button>
		</div>
		<div class="officier-section-body" id="officier-sec-extras">
		<div class="officer-grid">
		{foreach $darkmatterList as $ID => $Element}
			<div class="build-card officer-card officer-extra-card{if $Element.timeLeft > 0} is-active{/if}">
				<div class="officer-card-band">
					<a class="officer-card-name" href="#" onclick="return Dialog.info({$ID})">{$LNG.tech.{$ID}}</a>
					<span class="build-card-sub">{$Element.time|time}</span>
				</div>
				<div class="build-card-art officer-card-art" onclick="return Dialog.info({$ID})">
					<img class="officer-card-img" src="{$dpath}gebaeude/{$ID}.gif?v={$REV}" alt="" loading="lazy" width="172" height="172">
				</div>
				<div class="build-card-meta">
					<div class="build-card-costs">{foreach $Element.costResources as $RessID => $RessAmount}<span class="officer-cost{if $Element.costOverflow[$RessID] != 0} is-short{/if}"><b>{$RessAmount|number}</b> <img src="{$dpath}images/{$RessID}.png?v={$REV}" alt="{$LNG.tech.{$RessID}}" title="{$LNG.tech.{$RessID}}" width="16" height="16"></span>{/foreach}</div>
					{if !empty($Element.elementBonus)}
					<ul class="ability-card-bonuses officier-card-bonuses">
						{foreach $Element.elementBonus as $BonusName => $Bonus}
						<li>{if $Bonus[0] < 0}-{else}+{/if}{if $Bonus[1] == 0}{abs($Bonus[0] * 100)}%{else}{floatval($Bonus[0])}{/if} {$LNG.bonus.$BonusName}</li>
						{/foreach}
					</ul>
					{/if}
				</div>
				<div class="build-card-action officer-card-action">
				{if $Element.timeLeft > 0}
					<span class="officer-state is-max">{$LNG.of_active} : <span id="time_{$ID}">-</span></span>
				{elseif !$darkmatterOn}
					<span class="officer-state is-short">{$LNG.of_module_off_short}</span>
				{elseif $Element.buyable}
					<form action="game.php?page=officier" method="post" class="officer-form">
						<input type="hidden" name="id" value="{$ID}">
						<button type="submit" class="officer-btn">{$LNG.of_recruit}</button>
					</form>
				{else}
					<span class="officer-state is-short">{$LNG.of_recruit}</span>
				{/if}
				</div>
			</div>
		{/foreach}
		</div>
		</div>
	</section>
{/if}
