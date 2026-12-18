<!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>{$title}</title>
	<link rel="stylesheet" href="../styles/resource/font-awesome/4.5.0/css/font-awesome.min.css">
	<link rel="stylesheet" href="../styles/resource/css/install/main.css?v={$REV|default:''}">
	<link rel="shortcut icon" href="../favicon.ico" type="image/x-icon">
</head>
<body>
<main>
	<header><a href="index.php">Risistar</a><span>{$header|default:$LNG.menu_install}</span></header>
	{if !empty($stage)}
	<ol class="steps">
		{foreach $LNG.install_steps as $number => $label}
		<li{if $number < $stage} class="done"{elseif $number == $stage} class="current" aria-current="step"{/if}><i>{if $number < $stage}<span class="fa fa-check"></span>{else}{$number}{/if}</i><span>{$label}</span></li>
		{/foreach}
	</ol>
	{/if}
	<section>
	{if !empty($error)}<div class="notice bad" role="alert"><p>{$error}</p>{if !empty($detail)}<pre>{$detail|escape}</pre>{/if}</div>{/if}
