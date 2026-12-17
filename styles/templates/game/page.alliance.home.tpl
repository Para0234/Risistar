{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	<section class="rs-panel rs-panel-wide ally-panel ally-hero">
		<header class="rs-panel-head ally-hero-head">
			<span class="ally-kicker">{$LNG.al_your_ally}</span>
			<h2 class="rs-panel-title ally-title"><span class="ally-tag">[{$ally_tag}]</span> <span class="ally-name">{$ally_name}</span></h2>
		</header>
		{if $ally_image}
		<div class="ally-banner"><img src="{$ally_image|escape:'html'}" alt="{$ally_tag}" loading="lazy" referrerpolicy="no-referrer"></div>
		{/if}
		<dl class="ally-facts">
			<div class="ally-fact"><dt>{$LNG.al_ally_info_members}</dt><dd>{$ally_members|number} / {$ally_max_members|number}</dd></div>
			<div class="ally-fact"><dt>{$LNG.al_home_rank}</dt><dd>{$rankName}</dd></div>
			{if $ally_web}
			<div class="ally-fact ally-fact--wide"><dt>{$LNG.al_home_website}</dt><dd><a href="{$ally_web|escape:'html'}" target="_blank" rel="noopener noreferrer">{$ally_web|escape:'html'}</a></dd></div>
			{/if}
		</dl>
		<nav class="ally-actionbar" aria-label="{$LNG.al_your_ally|escape:'html'}">
			{if $rights.MEMBERLIST}<a class="ally-btn" href="game.php?page=alliance&amp;mode=memberList">{$LNG.al_user_list}</a>{/if}
			{if $rights.ROUNDMAIL}<a class="ally-btn" href="game.php?page=alliance&amp;mode=circular" onclick="return Dialog.open(this.href, 650, 470);">{$LNG.al_circular_message}</a>{/if}
			{if isModuleAvailable($smarty.const.MODULE_CHAT)}<a class="ally-btn" href="#" onclick="return Dialog.AllianceChat();">{$LNG.al_goto_chat}</a>{/if}
			{if $rights.SEEAPPLY && ($rights.MANAGEAPPLY || $applyCount > 0)}<a class="ally-btn{if $applyCount > 0} ally-btn--accent{/if}" href="game.php?page=alliance&amp;mode=admin&amp;action=mangeApply"{if $applyCount > 0} title="{$requests|escape:'html'}"{/if}>{$LNG.al_nav_applies}{if $applyCount > 0} <span class="ally-badge">{$applyCount}</span>{/if}</a>{/if}
			{if $rights.ADMIN}<a class="ally-btn" href="game.php?page=alliance&amp;mode=admin">{$LNG.al_manage_alliance}</a>{/if}
		</nav>
	</section>

	{if $rights.EVENTS}
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_events}</h2></header>
		{if $ally_events}
		<div class="ally-events">
			{foreach $ally_events as $member => $events}
			<div class="ally-event-group">
				<h3 class="ally-subtitle">{$member}</h3>
				<ul class="ally-event-list">
					{foreach $events as $index => $fleet}
					<li class="ally-event"><span id="fleettime_{$index}" class="fleets ally-event-time" data-fleet-end-time="{$fleet.returntime}" data-fleet-time="{$fleet.resttime}">-</span><span class="ally-event-text">{$fleet.text}</span></li>
					{/foreach}
				</ul>
			</div>
			{/foreach}
		</div>
		{else}
		<p class="ally-empty">{$LNG.al_no_events}</p>
		{/if}
	</section>
	{/if}

	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_home_presentation}</h2></header>
		{if $ally_description}
		<div class="ally-bb-content">{$ally_description}</div>
		{else}
		<p class="ally-empty">{$LNG.al_description_message}</p>
		{/if}
	</section>

	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_inside_section}</h2></header>
		{if $ally_text}
		<div class="ally-bb-content">{$ally_text}</div>
		{else}
		<p class="ally-empty">{$LNG.al_home_no_internal}</p>
		{/if}
	</section>

	{if $DiploInfo}
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_diplo}</h2></header>
		<ul class="ally-diplo-list">
			{foreach $DiploInfo as $level => $pacts}{foreach $pacts as $pact}
			<li class="ally-diplo"><span class="ally-diplo-badge ally-diplo-badge--{$level}">{$LNG.al_diplo_level[$level]}</span><a href="game.php?page=alliance&amp;mode=info&amp;id={$pact.1}"><span class="ally-tag">[{$pact.3}]</span> {$pact.0}</a></li>
			{/foreach}{/foreach}
		</ul>
	</section>
	{/if}

	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.pl_fightstats}</h2></header>
		<dl class="ally-stats">
			<div class="ally-stat"><dt>{$LNG.pl_totalfight}</dt><dd>{$totalfight|number}</dd></div>
			<div class="ally-stat ally-stat--won"><dt>{$LNG.pl_fightwon}</dt><dd>{$fightwon|number}{if $totalfight} <small>({round($fightwon / $totalfight * 100, 2)} %)</small>{/if}</dd></div>
			<div class="ally-stat ally-stat--lost"><dt>{$LNG.pl_fightlose}</dt><dd>{$fightlose|number}{if $totalfight} <small>({round($fightlose / $totalfight * 100, 2)} %)</small>{/if}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_fightdraw}</dt><dd>{$fightdraw|number}{if $totalfight} <small>({round($fightdraw / $totalfight * 100, 2)} %)</small>{/if}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_unitsshot}</dt><dd>{$unitsshot}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_unitslose}</dt><dd>{$unitslose}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_dermetal}</dt><dd>{$dermetal}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_dercrystal}</dt><dd>{$dercrystal}</dd></div>
		</dl>
	</section>

	{if !$isOwner}
	<div class="ally-leave">
		<form action="game.php?page=alliance&amp;mode=close" method="post" data-rs-confirm="{$LNG.al_leave_ally|escape:'html'}"><button type="submit" class="ally-btn ally-btn--danger ally-btn--small">{$LNG.al_leave_alliance}</button></form>
	</div>
	{/if}
</div>
{/block}
