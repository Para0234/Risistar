{block name="title" prepend}{$LNG.lm_trader}{/block}
{block name="content"}
<form id="traderForm" class="trader" action="" method="post" data-stock="{$tradeStock}">
	<input type="hidden" name="mode" value="send">
	<input type="hidden" name="resource" value="{$tradeResourceID}">
	<section class="trader-panel">
		<header class="trader-head">
			<h2 class="trader-title">{$LNG.lm_trader}</h2>
			<a class="trader-back" href="game.php?page=trader">{$LNG.tr_change_resource}</a>
		</header>
		<div class="trader-block">
			<div class="trader-block-label">{$LNG.tr_you_get}</div>
			{foreach $tradeResources as $tradeResource}
			<div class="trader-row trader-res-{$tradeResource}">
				<img class="trader-row-icon" src="{$dpath}images/{$resource[$tradeResource]}.png" alt="" width="52" height="32">
				<label class="trader-row-name" for="resource{$tradeResource}">{$LNG.tech[$tradeResource]}</label>
				<span class="trader-row-field">
					<span class="trader-input-group"><input name="trade[{$tradeResource}]" id="resource{$tradeResource}" class="trade_input" type="text" inputmode="numeric" autocomplete="off" value="0" data-resource="{$tradeResource}" aria-describedby="resource{$tradeResource}Shortly"><button type="button" class="trader-max" data-for="resource{$tradeResource}" title="{$LNG.tr_max_long}" aria-label="{$LNG.tr_max_long} : {$LNG.tech[$tradeResource]}">{$LNG.bd_max_ships}</button></span>
					<span class="trader-short" id="resource{$tradeResource}Shortly" aria-live="polite">0</span>
				</span>
			</div>
			{/foreach}
		</div>
		<div class="trader-block trader-pay">
			<div class="trader-block-label">{$LNG.tr_you_pay}</div>
			<div class="trader-row trader-res-{$tradeResourceID}">
				<img class="trader-row-icon" src="{$dpath}images/{$resource[$tradeResourceID]}.png" alt="" width="52" height="32">
				<span class="trader-row-name">{$LNG.tech.$tradeResourceID}</span>
				<span class="trader-total"><span id="ress" aria-live="polite">0</span></span>
			</div>
			<ul class="trader-facts">
				{if $traderFee > 0}<li>{$LNG.tr_trader_margin} <span id="traderMargin">0</span> {$LNG.tech.$tradeResourceID}</li>{/if}
			</ul>
			<p class="trader-over" id="traderOver" role="status" hidden>{$tr_not_enough_stock}</p>
		</div>
		{if $requiredDarkMatter}
		<p class="trader-notice" role="status">{$requiredDarkMatter}</p>
		{/if}
		<div class="trader-actions">
			<div class="trader-dm{if $requiredDarkMatter} is-short{/if}">
				<img class="trader-dm-icon" src="{$dpath}images/{$resource[921]}.png" alt="" width="40" height="25">
				<span class="trader-dm-text"><span class="trader-dm-cost">{$traderDmCost}</span></span>
			</div>
			<button type="submit" class="trader-submit"{if $requiredDarkMatter} disabled{/if}>{$LNG.tr_exchange}</button>
		</div>
	</section>
</form>
{/block}
{block name="script" append}
<script type="text/javascript">
var charge = {$charge|json};
var traderFee = {$traderFee};
</script>
{/block}
