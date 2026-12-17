{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	<section class="rs-panel rs-panel-wide ally-panel ally-hero">
		<header class="rs-panel-head ally-hero-head">
			<span class="ally-kicker">{$LNG.al_ally_information}</span>
			<h2 class="rs-panel-title ally-title"><span class="ally-tag">[{$ally_tag}]</span> <span class="ally-name">{$ally_name}</span></h2>
		</header>
		{if $ally_image}
		<div class="ally-banner"><img src="{$ally_image|escape:'html'}" alt="{$ally_tag}" loading="lazy" referrerpolicy="no-referrer"></div>
		{/if}
		<dl class="ally-facts">
			<div class="ally-fact"><dt>{$LNG.al_ally_info_members}</dt><dd>{$ally_member_scount|number} / {$ally_max_members|number}</dd></div>
			{if $ally_web}
			<div class="ally-fact ally-fact--wide"><dt>{$LNG.al_home_website}</dt><dd><a href="{$ally_web|escape:'html'}" target="_blank" rel="noopener noreferrer">{$ally_web|escape:'html'}</a></dd></div>
			{/if}
		</dl>
		{if $ally_request}
		<div class="ally-actionbar">
			{if $ally_request_min_points}
			<a class="ally-btn ally-btn--primary" href="game.php?page=alliance&amp;mode=apply&amp;id={$ally_id}">{$LNG.al_info_apply}</a>
			{else}
			<p class="ally-notice ally-notice--warn">{$LNG.al_info_min_points}{$ally_request_min_points_info}</p>
			{/if}
		</div>
		{/if}
	</section>

	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_home_presentation}</h2></header>
		{if !empty($ally_description)}
		<div class="ally-bb-content">{$ally_description}</div>
		{else}
		<p class="ally-empty">{$LNG.al_description_message}</p>
		{/if}
	</section>

	{if $diplomaticData}
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_diplo}</h2></header>
		<ul class="ally-diplo-list">
			{foreach $diplomaticData as $level => $pacts}{foreach $pacts as $pact}
			<li class="ally-diplo"><span class="ally-diplo-badge ally-diplo-badge--{$level}">{$LNG.al_diplo_level[$level]}</span><a href="game.php?page=alliance&amp;mode=info&amp;id={$pact.1}"><span class="ally-tag">[{$pact.3}]</span> {$pact.0}</a></li>
			{/foreach}{/foreach}
		</ul>
	</section>
	{/if}

	{if !empty($statisticData)}
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.pl_fightstats}</h2></header>
		<dl class="ally-stats">
			<div class="ally-stat"><dt>{$LNG.pl_totalfight}</dt><dd>{$statisticData.totalfight|number}</dd></div>
			<div class="ally-stat ally-stat--won"><dt>{$LNG.pl_fightwon}</dt><dd>{$statisticData.fightwon|number}{if $statisticData.totalfight} <small>({round($statisticData.fightwon / $statisticData.totalfight * 100, 2)} %)</small>{/if}</dd></div>
			<div class="ally-stat ally-stat--lost"><dt>{$LNG.pl_fightlose}</dt><dd>{$statisticData.fightlose|number}{if $statisticData.totalfight} <small>({round($statisticData.fightlose / $statisticData.totalfight * 100, 2)} %)</small>{/if}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_fightdraw}</dt><dd>{$statisticData.fightdraw|number}{if $statisticData.totalfight} <small>({round($statisticData.fightdraw / $statisticData.totalfight * 100, 2)} %)</small>{/if}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_unitsshot}</dt><dd>{$statisticData.unitsshot}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_unitslose}</dt><dd>{$statisticData.unitslose}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_dermetal}</dt><dd>{$statisticData.dermetal}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_dercrystal}</dt><dd>{$statisticData.dercrystal}</dd></div>
		</dl>
	</section>
	{/if}
</div>
{/block}
