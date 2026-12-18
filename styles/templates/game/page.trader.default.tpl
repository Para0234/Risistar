{block name="title" prepend}{$LNG.lm_trader}{/block}
{block name="content"}
<div class="trader">
	<section class="trader-panel">
		<header class="trader-head">
			<h2 class="trader-title">{$LNG.lm_trader}</h2>
		</header>
		<p class="trader-lead">{$LNG.tr_pick_resource}</p>
		<div class="trader-cards">
			{foreach $charge as $resourceID => $chargeData}
			<form class="trader-card-form" action="game.php?page=trader" method="post">
				<input type="hidden" name="mode" value="trade">
				<input type="hidden" name="resource" value="{$resourceID}">
				<button type="submit" class="trader-card trader-res-{$resourceID}">
					<img class="trader-card-icon" src="{$dpath}images/{$resource.$resourceID}.png" alt="" width="52" height="32">
					<span class="trader-card-text">
						<span class="trader-card-name">{$LNG.tech.$resourceID}</span>
						<span class="trader-card-for">{$tradeFor.$resourceID}</span>
					</span>
				</button>
			</form>
			{/foreach}
		</div>
		{if $requiredDarkMatter}
		<p class="trader-notice" role="status"><strong>{$requiredDarkMatter}</strong></p>
		{/if}
	</section>
</div>
{/block}
