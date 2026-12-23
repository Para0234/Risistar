<!DOCTYPE html>
<!--[if lt IE 7 ]> <html lang="{$lang}" class="no-js ie6"> <![endif]-->
<!--[if IE 7 ]>    <html lang="{$lang}" class="no-js ie7"> <![endif]-->
<!--[if IE 8 ]>    <html lang="{$lang}" class="no-js ie8"> <![endif]-->
<!--[if IE 9 ]>    <html lang="{$lang}" class="no-js ie9"> <![endif]-->
<!--[if (gt IE 9)|!(IE)]><!--> <html lang="{$lang}" class="no-js"> <!--<![endif]-->
<head>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="stylesheet" type="text/css" href="styles/resource/css/login/styles.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="styles/resource/css/login/responsive.css?v={$REV}">
	<link rel="stylesheet" href="styles/resource/font-awesome/4.5.0/css/font-awesome.min.css" />
	<link rel="stylesheet" type="text/css" href="styles/resource/css/base/jquery.fancybox.css?v={$REV}">
	<link rel="stylesheet" type="text/css" href="styles/resource/css/base/dialog.css?v={$REV}">
	<link rel="shortcut icon" href="./favicon.ico" type="image/x-icon">
	<title>{block name="title"} - {$gameName}{/block}</title>
	<meta name="generator" content="Risistar {$VERSION}">
	<!--
		Risistar is based on 2Moons, created by Jan-Otto Kröpke (2009-2016) and licensed under MIT.
		https://github.com/Para0234/Risistar
	-->
	<meta name="keywords" content="Risistar, jeu spatial, navigateur, 2Moons">
	<meta name="description" content="A spatial game powered by RSA and pure laziness"> <!-- Noob Check :) -->
	<!-- New code -->

	<!--[if lt IE 9]>
	<script src="scripts/base/html5.js?v={$REV}"></script>
	<![endif]-->
	<script src="scripts/base/jquery.js?v={$REV}"></script>
	<script src="scripts/base/jquery.cookie.js?v={$REV}"></script>
	<script src="scripts/base/jquery.fancybox.js?v={$REV}"></script>
	<script src="scripts/base/dialog.js?v={$REV}-post"></script>
	<script src="scripts/login/main.js?v={$REV}"></script>
	<script>{if isset($code)}var loginError = {$code|json};{/if}</script>
	{block name="script"}{/block}	
</head>
<body id="{$smarty.get.page|htmlspecialchars|default:'overview'}" class="{$bodyclass}">