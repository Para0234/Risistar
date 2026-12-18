<!DOCTYPE html>

<!--[if lt IE 7 ]> <html lang="{$lang}" class="no-js ie6"> <![endif]-->
<!--[if IE 7 ]>    <html lang="{$lang}" class="no-js ie7"> <![endif]-->
<!--[if IE 8 ]>    <html lang="{$lang}" class="no-js ie8"> <![endif]-->
<!--[if IE 9 ]>    <html lang="{$lang}" class="no-js ie9"> <![endif]-->
<!--[if (gt IE 9)|!(IE)]><!--> <html lang="{$lang}" class="no-js"> <!--<![endif]-->
<head>
	<title>{block name="title"} - {$uni_name} - {$game_name}{/block} </title>
	<meta name="generator" content="2Moons {$VERSION}">
	<!-- 
		This website is powered by 2Moons {$VERSION}
		2Moons is a free Space Browsergame initially created by Jan Kröpke and licensed under GNU/GPL.
		2Moons is copyright 2009-2013 of Jan Kröpke. Extensions are copyright of their respective owners.
		Information and contribution at http://2moons.cc/
	-->
	{if !empty($goto)}
	<meta http-equiv="refresh" content="{$gotoinsec};URL={$goto}">
	{/if}
	<meta http-equiv="content-type" content="text/html; charset=UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<script type="text/javascript">
	(function() {
		var stored = null;
		try { stored = localStorage.getItem('risistar.nav'); } catch (e) {}
		var collapsed = stored === 'collapsed' ? true : (stored === 'expanded' ? false : window.matchMedia('(max-width: 1100px)').matches);
		document.documentElement.classList.add(collapsed ? 'nav-collapsed' : 'nav-expanded');
	})();
	</script>
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/boilerplate.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/main.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/jquery.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/jquery.fancybox.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="{$dpath}formate.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive.css?v={$REV}">
	{assign var=responsivePage value=$smarty.get.page|default:'overview'}
	{if $responsivePage == 'overview' || $responsivePage == 'buildings' || $responsivePage == 'research' || $responsivePage == 'shipyard' || $responsivePage == 'officier'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-build.css?v={$REV}">
	{elseif $responsivePage == 'imperium' || $responsivePage == 'spyReports' || $responsivePage == 'resources'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-empire.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/class-icons.css?v={$REV}">
	{elseif $responsivePage == 'expeditions'}
	<link rel="stylesheet" href="./styles/resource/css/ingame/class-icons.css?v={$REV}">
	<link rel="stylesheet" href="./styles/resource/css/ingame/expeditions.css?v={$REV}">
	{elseif $responsivePage == 'galaxy'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-galaxy.css?v={$REV}">
	{elseif $responsivePage == 'fleetTable' || $responsivePage == 'fleetStep1' || $responsivePage == 'fleetStep2' || $responsivePage == 'fleetStep3'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/fleet-speed.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-fleet.css?v={$REV}">
	{elseif $responsivePage == 'battleSimulator' || $responsivePage == 'raport'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-combat.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/class-icons.css?v={$REV}">
	{elseif $responsivePage == 'messages' || $responsivePage == 'notes'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-messages.css?v={$REV}">
	{elseif $responsivePage == 'achievements' || $responsivePage == 'statistics' || $responsivePage == 'battleHall'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-rankings.css?v={$REV}">
	{elseif $responsivePage == 'alliance'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-alliance.css?v={$REV}">
	{elseif $responsivePage == 'trader'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-trader.css?v={$REV}">
	{/if}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/dialog.css?v={$REV}">
	{if $responsivePage == 'ticket'}
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/validationEngine.jquery.css?v={$REV}">
	{/if}
	<link rel="shortcut icon" href="./favicon.ico" type="image/x-icon">
	<script type="text/javascript">
	var ServerTimezoneOffset = {$Offset};
	var serverTime 	= new Date({$date.0}, {$date.1 - 1}, {$date.2}, {$date.3}, {$date.4}, {$date.5});
	var startTime	= serverTime.getTime();
	var localTime 	= serverTime;
	var localTS 	= startTime;
	var Gamename	= document.title;
	var Ready		= "{$LNG.ready}";
	var Skin		= "{$dpath}";
	var Lang		= "{$lang}";
	var head_info	= "{$LNG.fcm_info}";
	var auth		= {$authlevel|default:'0'};
	var days 		= {$LNG.week_day|json|default:'[]'} 
	var months 		= {$LNG.months|json|default:'[]'} ;
	var tdformat	= "{$LNG.js_tdformat}";
	var queryString	= "{$queryString|escape:'javascript'}";
	var isPlayerCardActive	= "{$isPlayerCardActive|json}";
	var combatReportInTab	= {$combatReportInTab|default:false|json};
	var LayoutLNG = {
		navExpand: {$LNG.nav_expand|default:'Afficher le menu'|json},
		navCollapse: {$LNG.nav_collapse|default:'Réduire le menu'|json},
		favoriteAdd: {$LNG.nav_favorite_add|default:'Ajouter aux favoris'|json},
		favoriteRemove: {$LNG.nav_favorite_remove|default:'Retirer des favoris'|json},
		favoritesOpen: {$LNG.nav_favorites_open|default:'Afficher les favoris'|json},
		favoritesClose: {$LNG.nav_favorites_close|default:'Masquer les favoris'|json},
		zeroShow: {$LNG.zero_show|default:'Afficher les lignes à 0'|json},
		zeroHide: {$LNG.zero_hide|default:'Masquer les lignes à 0'|json}
	};

	// The clock moves by whole seconds of real time, so a tab the browser slowed down in the
	// background catches up as soon as it wakes.
	var serverClockTick = Date.now();
	setInterval(function() {
		var steps = Math.floor((Date.now() - serverClockTick) / 1000);
		if (steps > 0) {
			serverTime.setTime(serverTime.getTime() + steps * 1000);
			serverClockTick += steps * 1000;
		} else if (steps < 0) {
			serverClockTick = Date.now();
		}
	}, 1000);
	</script>
	<script type="text/javascript" src="./scripts/base/jquery.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/jquery.ui.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/jquery.cookie.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/jquery.fancybox.js?v={$REV}"></script>
	{if $responsivePage == 'ticket'}
	<script type="text/javascript" src="./scripts/base/jquery.validationEngine.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/l18n/validationEngine/jquery.validationEngine-{$lang}.js?v={$REV}"></script>
	{/if}
	<script type="text/javascript" src="./scripts/base/tooltip.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/dialog.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/game/base.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/game/layout.js?v={$REV}"></script>
	{foreach item=scriptname from=$scripts}
	<script type="text/javascript" src="./scripts/game/{$scriptname}.js?v={$REV}"></script>
	{/foreach}
	{block name="script"}{/block}
	<script type="text/javascript">
	$(function() {
		{$execscript}
	});
	</script>
</head>
<body id="{$smarty.get.page|htmlspecialchars|default:'overview'}" class="{$bodyclass}">
	<div id="tooltip" class="tip"></div>
