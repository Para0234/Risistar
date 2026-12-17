{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page">
	{include file="shared.alliance.adminNav.tpl" allyNav="apply"}
	<section class="rs-panel rs-panel-wide ally-panel">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_request_list}</h2></header>
		{if $applyList}
		<ul class="ally-apply-list">
			{foreach $applyList as $applyRow}
			<li><a class="ally-apply-item" href="game.php?page=alliance&amp;mode=admin&amp;action=detailApply&amp;id={$applyRow.id}"><span class="ally-apply-name">{$applyRow.username}</span><span class="ally-apply-date">{$applyRow.time}</span><span class="ally-apply-go" aria-hidden="true">&rarr;</span></a></li>
			{/foreach}
		</ul>
		{else}
		<p class="ally-empty">{$LNG.al_no_requests}</p>
		{/if}
	</section>
</div>
{/block}
