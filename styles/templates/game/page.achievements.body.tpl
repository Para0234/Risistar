{block name="title" prepend}{$LNG.achievements_name}{/block}
{block name="content"}
{* Grades: Verrouillé, Bronze, Argent, Or by tiers claimed, Diamant once complete. A series never shows how many tiers it has. *}
<div class="achievements-page" data-ach-root data-initial-cat="{$initialCategory|escape}">
	<section class="ach-showcase" aria-labelledby="ach-showcase-title">
		<div class="ach-kpi">
			<div class="ach-kpi-stats">
				<h2 id="ach-showcase-title" class="ach-title">{$LNG.achievements_badges}</h2>
				{if $masteredCount > 0}<span class="ach-kpi-item">{$LNG.achievements_mastered_plural|default:'Maîtrisés'} : <strong class="ach-kpi-diamond">{$masteredCount}</strong></span>{/if}
			</div>
			<div class="ach-filters" role="group" aria-label="{$LNG.achievements_filters|default:'Affichage des succès'}">
				{if $claimable > 0}
				<button type="button" class="ach-filter is-ready-filter" data-ach-mode="ready" aria-pressed="false">{$LNG.achievements_to_claim|default:'À réclamer'} ({$claimable})</button>
				{/if}
			</div>
		</div>

		<ul class="ach-badges">
		{foreach $categories as $key => $category}
			<li class="ach-badge-item">
				<a class="ach-medal is-{$category.grade}{if $category.ready} has-ready{/if}{if $key == $initialCategory} is-selected{/if}" href="#cat-{$key}" data-ach-pick="{$key}" aria-controls="cat-{$key}">
					<span class="ach-medal-art"><img class="ach-medal-img" src="styles/achievements/{$category.emblem}?v={$REV}" alt="" width="88" height="88" loading="lazy"></span>
					<span class="ach-medal-name">{$category.title|escape}</span>
					{if $category.ready}<span class="ach-medal-dot" title="{$category.ready} {$LNG.achievements_to_claim|default:'à réclamer'}">{$category.ready}</span>{/if}
				</a>
			</li>
		{/foreach}
		</ul>
	</section>

	<div class="ach-list">
	{foreach $categories as $key => $category}
		<div class="achievements-cat-row" data-ach-cat="{$key}" data-ach-ready="{if $category.ready}1{else}0{/if}">
			<details id="cat-{$key}" class="ach-cat is-{$category.grade}"{if $category.ready || $key == $initialCategory} open{/if}>
				<summary class="ach-cat-head">
					<span class="ach-cat-medal is-{$category.grade}"><img src="styles/achievements/{$category.emblem}?v={$REV}" alt="" width="56" height="56" loading="lazy"></span>
					<span class="ach-cat-titles">
						<span class="ach-cat-title">{$category.title|escape}</span>
						{if $category.grade != 'locked'}<span class="ach-cat-grade"><span class="ach-grade-name">{$category.gradeLabel|escape}</span></span>{/if}
						{if !empty($category.earnedBonus)}<span class="ach-cat-bonus">{$category.earnedBonus|escape}</span>{/if}
					</span>
					{if $category.ready}<span class="ach-ready-pill">{$category.ready} {$LNG.achievements_to_claim|default:'à réclamer'}</span>{/if}
					<span class="ach-cat-chevron" aria-hidden="true"></span>
				</summary>
				<div class="ach-tiers">
				{foreach $category.items as $item}
					{if !empty($item.locked)}
					<article class="ach-tier is-locked-tier">
						<span class="ach-tier-icon is-dim" aria-hidden="true"><img src="styles/achievements/{$item.emblem}?v={$REV}" alt="" width="48" height="48" loading="lazy"></span>
						<div class="ach-tier-body">
							<p class="ach-tier-title">{$item.title|escape}</p>
						</div>
					</article>
					{elseif !empty($item.secret)}
					<article class="ach-tier is-secret">
						<span class="ach-tier-icon is-secret-medal" aria-hidden="true"><img src="styles/achievements/{$item.emblem}?v={$REV}" alt="" width="48" height="48" loading="lazy"><span class="ach-secret-q">?</span></span>
						<div class="ach-tier-body">
							<p class="ach-tier-kicker">Secret</p>
							<p class="ach-tier-hint"><em>{$item.hint|escape}</em></p>
						</div>
						<div class="ach-tier-status"><span class="ach-status is-secret">{$LNG.achievements_locked|default:'Verrouillé'}</span></div>
					</article>
					{else}
					<article class="ach-tier {if $item.claimed}is-claimed{elseif $item.claimable}is-ready{else}is-progress{/if}">
						<span class="ach-tier-icon is-{$item.tierGrade}{if !$item.claimed && !$item.claimable} is-dim{/if}" aria-hidden="true"><img src="styles/achievements/{$item.emblem}?v={$REV}" alt="" width="48" height="48" loading="lazy"></span>
						<div class="ach-tier-body">
							<p class="ach-tier-title">{$item.title|escape}</p>
							<p class="ach-tier-desc">{foreach $item.reqs as $req}{if !$req@first}<span class="ach-req-sep">{if !empty($item.any)} ou {else} · {/if}</span>{/if}<span class="ach-req{if $req.met} is-met{/if}">{$req.label|escape}{if $req.current !== null && $req.target !== null} <span class="ach-req-val"><strong class="ach-req-cur">{$req.current|escape}</strong><span class="ach-req-slash">/</span><span class="ach-req-target">{$req.target|escape}</span></span>{elseif $req.target !== null} <span class="ach-req-target">{$req.target|escape}</span>{/if}</span>{/foreach}</p>
							{if !$item.claimed && !$item.claimable}
							<div class="ach-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{$item.progress}" aria-label="{$LNG.achievements_progress|default:'Progression'}"><span class="ach-progress-fill" style="width: {$item.progress}%"></span></div>
							{/if}
							{if $item.claimed}<p class="ach-tier-reward">{$item.reward|escape}</p>{/if}
						</div>
						<div class="ach-tier-status">
						{if $item.claimed}
							<span class="ach-status is-claimed">{$LNG.achievements_claimed|default:'Obtenu'}</span>
						{elseif $item.claimable}
							<form method="post" action="game.php?page=achievements#cat-{$key}" class="ach-claim-form">
								<input type="hidden" name="token" value="{$claimToken}">
								<button type="submit" name="claim" value="{$item.flag}" class="ach-claim">{$LNG.achievements_claim|default:'Réclamer'}</button>
							</form>
						{else}
							<span class="ach-status is-progress">{$LNG.achievements_in_progress|default:'En cours'}</span>
						{/if}
						</div>
					</article>
					{/if}
				{/foreach}
				</div>
			</details>
		</div>
	{/foreach}
	</div>
</div>
{/block}
{block name="script" append}<script src="scripts/game/achievements.js?v={$REV}"></script>{/block}
