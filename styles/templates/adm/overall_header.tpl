<!DOCTYPE html>
<html lang="{$lang}" class="no-js">
<head>
	<title>{$title}</title>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	{if !empty($goto)}
	<meta http-equiv="refresh" content="{$gotoinsec};URL={$goto}">
	{/if}
	<meta http-equiv="content-type" content="text/html; charset=UTF-8">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/boilerplate.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/main.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/jquery.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/jquery.fancybox.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/validationEngine.jquery.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/theme/gow/formate.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/base/dialog.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="./styles/resource/css/admin/main.css?v={$REV}">
	<link rel="shortcut icon" href="./favicon.ico" type="image/x-icon">
	<script type="text/javascript">
	var ServerTimezoneOffset = {$Offset};
	var serverTime 	= new Date({$date.0}, {$date.1 - 1}, {$date.2}, {$date.3}, {$date.4}, {$date.5});
	var xsize 	= screen.width;
	var ysize 	= screen.height;
	var breite	= 720;
	var hoehe	= 300;
	var xpos	= (xsize-breite) / 2;
	var ypos	= (ysize-hoehe) / 2;
	var Ready		= "{$LNG.ready}";
	var Skin		= "{$dpath}";
	var Lang		= "{$lang}";
	var head_info	= "{$LNG.fcm_info}";
	var days 		= {$LNG.week_day|json|default:'[]'};
	var months 		= {$LNG.months|json|default:'[]'};
	var tdformat	= "{$LNG.js_tdformat}";
	function openEdit(id, type) {
		var editlist = window.open("?page=qeditor&edit="+type+"&id="+id, "edit", "scrollbars=yes,statusbar=no,toolbar=no,location=no,directories=no,resizable=yes,menubar=no,width=900,height=640,screenX="+((xsize-900)/2)+",screenY="+((ysize-640)/2)+",top="+((ysize-640)/2)+",left="+((xsize-900)/2));
		if (editlist) { editlist.focus(); }
	}
	</script>
	<script type="text/javascript" src="./scripts/base/jquery.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/jquery.ui.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/jquery.cookie.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/jquery.fancybox.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/jquery.validationEngine.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/l18n/validationEngine/jquery.validationEngine-{$lang}.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/tooltip.js?v={$REV}"></script>
	<script type="text/javascript" src="./scripts/base/dialog.js?v={$REV}-post"></script>
	<script type="text/javascript" src="./scripts/game/base.js?v={$REV}-post"></script>
	{foreach item=scriptname from=$scripts}
	<script type="text/javascript" src="./scripts/game/{$scriptname}.js?v={$REV}"></script>
	{/foreach}
	<script type="text/javascript">
	$(function() {
		{$execscript}
	});
	</script>
</head>
<body id="{$adm_page|escape:'html'|default:'overview'}" class="{$bodyclass|escape:'html'}{if $adm_show_shell} adm-has-shell{/if}">
	<div id="tooltip" class="tip"></div>
{if $adm_show_shell}
<div class="adm-shell" id="admShell">
	<aside class="adm-sidebar" id="admSidebar" aria-label="Navigation administration">
		<div class="adm-brand">
			<a href="admin.php?page=overview" class="adm-brand-link">
				<span class="adm-brand-name">{$adm_game_name|default:'Risistar'}</span>
				<span class="adm-brand-sub">Administration</span>
			</a>
			<button type="button" class="adm-sidebar-close" id="admSidebarClose" aria-label="Fermer le menu">&times;</button>
		</div>
		<input type="search" id="admFilter" placeholder="Filtrer le menu" aria-label="Filtrer le menu">
        <p id="admNoMatch" hidden>Aucun résultat</p>
        <nav class="adm-nav">
			{foreach $adm_nav.groups as $group}
			<div class="adm-nav-group">
				<div class="adm-nav-heading">{$group.heading}</div>
				<ul>
					{foreach $group.entries as $entry}<li data-keywords="{$entry.keywords|escape}"><a href="{$entry.href|escape}" class="{if $entry.danger}is-danger{/if}{if $entry.active} is-active{/if}">{$entry.label}{if $entry.badge > 0} <span class="adm-badge">{$entry.badge}</span>{/if}</a></li>
					{/foreach}
				</ul>
			</div>
			{/foreach}
		</nav>
	</aside>
	<div class="adm-backdrop" id="admBackdrop"></div>
	<div class="adm-main">
		<header class="adm-topbar">
			<div class="adm-topbar-left">
				<button type="button" class="adm-menu-toggle" id="admMenuToggle" aria-controls="admSidebar" aria-expanded="false" aria-label="Menu">&#9776;</button>
				<span class="adm-topbar-title">{$LNG.adm_cp_title|default:'Administration'}</span>
			</div>
			<div class="adm-topbar-right">
				{if $adm_authlevel == $smarty.const.AUTH_ADM && $adm_multi_uni}
				<select id="universe" class="adm-uni-select" aria-label="Univers">
					{html_options options=$adm_available_unis selected=$adm_current_uni}
				</select>
				{/if}
				<span class="adm-user-pill">{$adm_username|escape:'html'}</span>
				<a href="game.php" class="adm-top-btn">Retour au jeu</a>
				<a href="admin.php?page=logout&amp;token={$adm_token}" class="adm-top-btn is-logout">{$LNG.adm_cp_logout|default:'Quitter'}</a>
			</div>
		</header>
		<main class="adm-content">
{if $adm_nav.tabs || $adm_nav.actions}
			<nav class="adm-tabs" aria-label="{$adm_nav.title|escape}">
				{foreach $adm_nav.tabs as $t}<a href="{$t.href|escape}"{if $t.active} aria-current="page"{/if}>{$t.label}</a>{/foreach}
				{if $adm_nav.actions}<span class="adm-tab-actions">{foreach $adm_nav.actions as $action}<a href="{$action.href|escape}&amp;token={$adm_token}"{if $action.confirm} data-rs-confirm="{$action.confirm|escape}"{/if}>{$action.label}</a>{/foreach}</span>{/if}
			</nav>
{/if}
{/if}
