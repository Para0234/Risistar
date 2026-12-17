{block name="title" prepend}{if $mode == "defense"}{$LNG.lm_defenses}{else}{$LNG.lm_shipshard}{/if}{/block}
{block name="content"}
{if !$NotBuilding}<table width="70%" id="infobox" style="border: 2px solid red; text-align:center;background:transparent"><tr><td>{$LNG.bd_building_shipyard}</td></tr></table><br><br>{/if}
{if !empty($BuildList)}
<section class="shipyard-queue">
	<div class="shipyard-queue-head">
		<span class="shipyard-queue-title">{$LNG.bd_shipyard_queue}</span>
		<span class="shipyard-queue-total" id="timeleft"></span>
	</div>
	<div class="shipyard-queue-now" id="bx"></div>
	<form class="shipyard-queue-body" action="game.php?page=shipyard&amp;mode={$mode}" method="post">
		<input type="hidden" name="action" value="delete">
		<select class="shipyard-queue-list" name="auftr[]" id="auftr" size="2" multiple><option>&nbsp;</option></select>
		<div class="shipyard-queue-foot">
			<span class="shipyard-queue-warning">{$LNG.bd_cancel_warning}</span>
			<input class="shipyard-queue-cancel" type="submit" value="{$LNG.bd_cancel_send}">
		</div>
	</form>
</section>
{/if}

<div class="build-grid" data-shipyard-mode="{$mode}" data-sub="{$buildSub}">
	{foreach $elementList as $ID => $Element}<form class="build-card-form" action="game.php?page=shipyard&amp;mode={$mode}" method="post">
<div class="build-card" style="position:relative; border-radius: 5px; width:172px; margin:5px; border:1px solid #000; height:324px; overflow:hidden; float:left; background:rgba(0,0,0,0.95);">
<div class="build-card-art" onclick="return Dialog.info({$ID})" style=" width:172px; height:172px; background:url('{$dpath}gebaeude/{$ID}.gif?v={$REV}'); background-size:100% 100%;"><div style="background:rgba(13, 16, 20, 0.95); border-bottom: 1px solid #000; width:100%;"><a class="tooltip" data-tooltip-content="<div style='max-width:200px;'>{$LNG.shortDescription.{$ID}|replace:'"':'\''}<br><br>						{$LNG.bd_remaining|replace:'"':'\''}<br>
						{foreach $Element.costOverflow as $ResType => $ResCount}
						{$LNG.tech.{$ResType}|replace:'"':'\''}: <span style='font-weight:700'>{$ResCount|number:($ResType == 921)}</span><br>
						{/foreach} </div>" style="font-weight:bold; font-size:1.1em;" href="#" onclick="return Dialog.info({$ID})">
		{$LNG.tech.{$ID}}</a>{if $buildSub != 3}<span class="build-card-sub" id="val_{$ID}">{if $Element.available != 0}<span class="build-card-sub-full">{$LNG.bd_available|trim}</span><span class="build-card-sub-short">{$LNG.bd_available_short}</span> <span class="build-card-sub-qty">{$Element.available|number}</span>{/if}</span>{/if}</div></div>
		<div class="build-card-time">{$LNG.fgf_time}:<span style="float:right;">{$Element.elementTime|time}</span></div>
		<div class="build-card-meta">
			<div class="build-card-costs" style="; height:100px; text-align:right;" >
					<span>{foreach $Element.costResources as $RessID => $RessAmount}
					<b><span style="color:{if $Element.costOverflow[$RessID] == 0}lime{else}red{/if}">{$RessAmount|number:($RessID == 921)}</span></b> <img src="{$dpath}images/{$RessID}.png" alt="{$LNG.tech.{$RessID}}" width="20" height="20"><br>
					{/foreach}</span>
					</div>
			{if $buildSub == 3}<div class="build-card-subwrap"><span class="build-card-sub" id="val_{$ID}">{if $Element.available != 0}<span class="build-card-sub-full">{$LNG.bd_available|trim}</span><span class="build-card-sub-short">{$LNG.bd_available_short}</span> <span class="build-card-sub-qty">{$Element.available|number}</span>{/if}</span></div>{/if}
		</div>
			
					{if $Element.AlreadyBuild}<div class="build-card-action" style="text-align:center; border:1px solid #000; border-radius: 5px; height:34px; background-color: rgba(200, 0, 0, 1);"><span style="color:#fff">{$LNG.bd_protection_shield_only_one}</span></div>
					{elseif $NotBuilding && $Element.buyable} 
					<div class="build-card-action build-card-order" style="text-align:center;">
						<div class="build-card-quantity-head"><label for="input_{$ID}">{$LNG.rs_amount}</label><span>{$LNG.bd_max_ships}. {$Element.maxBuildable|number}</span></div>
						<div class="build-card-quantity-control"><span class="build-card-quantity-field"><input class="build-card-quantity-input" type="text" name="fmenge[{$ID}]" id="input_{$ID}" size="{$maxlength}" maxlength="{$maxlength}" value="0" placeholder="0" inputmode="numeric" tabindex="{$smarty.foreach.FleetList.iteration}"></span><input class="build-card-quantity-max" type="button" value="{$LNG.bd_max_ships}" title="{$LNG.bd_max_ships_long}: {$Element.maxBuildable|number}" aria-label="{$LNG.bd_max_ships_long}: {$Element.maxBuildable|number}" onclick="$('#input_{$ID}').val('{$Element.maxBuildable}')"></div>
					<input type="submit" value="{$LNG.bd_build_ships}" class="build_submit" style="color:#fff; font-weight:bold; min-width:100%; margin:0px; text-align:center; border:1px solid #000; border-radius: 5px; height:19px; background-color:rgba(0, 0, 200, 1); vertical-align:center; "></div>
					{/if}

	</div></form>
	{/foreach}
</div>
	


{/block}
{block name="script" append}
<script type="text/javascript">
data			= {$BuildList|json};
bd_operating	= '{$LNG.bd_operating}';
bd_available	= '{$LNG.bd_available}';
bd_available_short	= '{$LNG.bd_available_short}';
time_units	= ['{$LNG.short_day}', '{$LNG.short_hour}', '{$LNG.short_minute}', '{$LNG.short_second}'];
</script>
<script src="scripts/game/shipyard.js?v={$REV}"></script>
{if !empty($BuildList)}
<script src="scripts/base/bcmath.js?v={$REV}"></script>
<script type="text/javascript">
$(function() {
    ShipyardInit();
});
</script>
{/if}
{/block}
