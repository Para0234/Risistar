{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	{include file="shared.alliance.adminNav.tpl" allyNav="apply"}
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head ally-head-row">
			<h2 class="rs-panel-title">{$request_from}</h2>
			<span class="ally-muted">{$apply_time}</span>
		</header>
		<dl class="ally-facts">
			<div class="ally-fact"><dt>{$LNG.pl_name}</dt><dd>{$applyDetail.username}</dd></div>
			<div class="ally-fact"><dt>{$LNG.pl_homeplanet}</dt><dd>{$applyDetail.name} <a href="#" onclick="parent.location = 'game.php?page=galaxy&galaxy={$applyDetail.galaxy}&system={$applyDetail.system}';return false;">[{$applyDetail.coordinates}]</a></dd></div>
			<div class="ally-fact"><dt>{$LNG.al_request_register_time}</dt><dd>{$register_time}</dd></div>
			<div class="ally-fact"><dt>{$LNG.al_request_last_onlinetime}</dt><dd>{$onlinetime}</dd></div>
		</dl>
		<div class="ally-table-wrap">
			<table class="ally-table ally-table--compact">
				<thead>
					<tr><th scope="col"><span class="ally-sr">{$LNG.pl_name}</span></th><th scope="col" class="is-num">{$LNG.pl_points}</th><th scope="col" class="is-num">{$LNG.pl_range}</th></tr>
				</thead>
				<tbody>
					<tr><th scope="row">{$LNG.pl_tech}</th><td class="is-num">{$applyDetail.tech_points}</td><td class="is-num">{$applyDetail.tech_rank}</td></tr>
					<tr><th scope="row">{$LNG.pl_builds}</th><td class="is-num">{$applyDetail.build_points}</td><td class="is-num">{$applyDetail.build_rank}</td></tr>
					<tr><th scope="row">{$LNG.pl_def}</th><td class="is-num">{$applyDetail.defs_points}</td><td class="is-num">{$applyDetail.defs_rank}</td></tr>
					<tr><th scope="row">{$LNG.pl_fleet}</th><td class="is-num">{$applyDetail.fleet_points}</td><td class="is-num">{$applyDetail.fleet_rank}</td></tr>
					<tr class="is-total"><th scope="row">{$LNG.pl_total}</th><td class="is-num">{$applyDetail.total_points}</td><td class="is-num">{$applyDetail.total_rank}</td></tr>
				</tbody>
			</table>
		</div>
	</section>

	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.pl_fightstats}</h2></header>
		<dl class="ally-stats">
			<div class="ally-stat"><dt>{$LNG.pl_totalfight}</dt><dd>{$applyDetail.total_fights}</dd></div>
			<div class="ally-stat ally-stat--won"><dt>{$LNG.pl_fightwon}</dt><dd>{$applyDetail.wons} <small>({$applyDetail.wons_percentage} %)</small></dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_fightdraw}</dt><dd>{$applyDetail.draws} <small>({$applyDetail.draws_percentage} %)</small></dd></div>
			<div class="ally-stat ally-stat--lost"><dt>{$LNG.pl_fightlose}</dt><dd>{$applyDetail.loos} <small>({$applyDetail.loos_percentage} %)</small></dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_unitsshot}</dt><dd>{$applyDetail.desunits}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_unitslose}</dt><dd>{$applyDetail.lostunits}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_dermetal}</dt><dd>{$applyDetail.kbmetal}</dd></div>
			<div class="ally-stat"><dt>{$LNG.pl_dercrystal}</dt><dd>{$applyDetail.kbcrystal}</dd></div>
		</dl>
	</section>

	{if !empty($applyDetail.text)}
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_message}</h2></header>
		<div class="ally-bb-content">{$applyDetail.text}</div>
	</section>
	{/if}

	<form action="game.php?page=alliance&amp;mode=admin&amp;action=sendAnswerToApply&amp;id={$applyDetail.applyID}" method="post" class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title"><label for="message">{$LNG.al_reply_to_request}</label></h2></header>
		<textarea name="text" id="message" class="ally-input" cols="40" rows="6"></textarea>
		<div class="ally-actions ally-actions--end">
			<button type="submit" name="answer" value="no" class="ally-btn ally-btn--danger">{$LNG.al_decline_request}</button>
			<button type="submit" name="answer" value="yes" class="ally-btn ally-btn--primary">{$LNG.al_acept_request}</button>
		</div>
	</form>
</div>
{/block}
