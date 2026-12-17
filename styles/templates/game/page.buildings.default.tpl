{block name="title" prepend}{$LNG.lm_buildings}{/block}
{block name="content"}
{function name=buildingRemaining}
		{$LNG.bd_remaining|replace:'"':'\''}<br>
		{foreach $overflow as $ResType => $ResCount}
		{$LNG.tech.{$ResType}|replace:'"':'\''}:
		<span style='font-weight:700'>{$ResCount|number:($ResType == 921)}</span><br>
		{/foreach}
{/function}
{if $destroyFailed}
	<div class="build-card-action" style="background-color:rgba(200, 0, 0, 1)">{$LNG.bd_destroy_failed}</div>
{/if}
{if !empty($Queue)}
<div id="buildlist" class="buildlist">
	<table style="width:100%;max-width:760px">
		{foreach $Queue as $List}
		{$ID = $List.element}
		<tr>
			<td style="width:70%;vertical-align:top;" class="left">
				{$List@iteration}.: 
				{if !$BuildInfoList[$ID].busy && $RoomIsOk && $CanBuildElement && $BuildInfoList[$ID].buyable}
				<form class="build_form" action="game.php?page=buildings" method="post">
					<input type="hidden" name="cmd" value="insert">
					<input type="hidden" name="building" value="{$ID}">
					<button type="submit" class="build_submit onlist">{$LNG.tech.{$ID}} {$List.level}{if $List.destroy} {$LNG.bd_dismantle}{/if}</button>
				</form>
				{else}{$LNG.tech.{$ID}} {$List.level} {if $List.destroy}{$LNG.bd_dismantle}{/if}{/if}
				{if $List@first}
				<br><br><div id="progressbar" data-time="{$List.resttime}"></div>
			</td>
			<td>
				<div id="time" data-time="{$List.time}"><br></div>
				<form action="game.php?page=buildings" method="post" class="build_form">
					<input type="hidden" name="cmd" value="cancel">
					<button type="submit" class="build_submit onlist">{$LNG.bd_cancel}</button>
				</form>
				{else}
			</td>
			<td>
				<form action="game.php?page=buildings" method="post" class="build_form">
					<input type="hidden" name="cmd" value="remove">
					<input type="hidden" name="listid" value="{$List@iteration}">
					<button type="submit" class="build_submit onlist">{$LNG.bd_cancel}</button>
				</form>
				{/if}
				<br><span style="color:lime" data-time="{$List.endtime}" class="timer">{$List.display}</span>
			</td>
		</tr>
	{/foreach}
	</table>
</div>
{/if}

<div class="build-grid" data-sub="{$buildSub}">
	{foreach $BuildInfoList as $ID => $Element}
	<div class="build-card" style="position:relative; border-radius: 5px; width:172px; margin:5px; border:1px solid #000; height:324px; float:left; background:rgba(0,0,0,0.95);">
		<div class="build-card-art" onclick="return Dialog.info({$ID})" style=" width:172px; height:172px; background:url('{$dpath}gebaeude/{$ID}.gif?v={$REV}'); background-size:100% 100%;"><div style="background:rgba(13, 16, 20, 0.95); width:100%;"><a class="tooltip" data-tooltip-content="
		<div style='max-width:200px;'>
		{$LNG.shortDescription.{$ID}|replace:'"':'\''}{if $ID == 135}<br><br>{$postMailRules|replace:'"':'\''}{/if}{if $ID != 135}<br><br>
		{if !empty($Element.infoEnergy)}
		{$LNG.bd_next_level|replace:'"':'\''}<br>
		{$Element.infoEnergy|replace:'"':'\''}<br><br>
		{/if}
		{buildingRemaining overflow=$Element.costOverflow}{/if} </div>" style="font-weight:bold; font-size:1.1em;" href="#" onclick="return Dialog.info({$ID})">{$LNG.tech.{$ID}}</a>{if $Element.level > 0 && ($buildSub != 3 || $ID == 135)}<span class="build-card-sub"><span class="build-card-sub-full">{$LNG.bd_lvl}</span><span class="build-card-sub-short">{$LNG.bd_lvl_short}</span> {$Element.level}{if $Element.maxLevel != 255 && $ID != 135}/{$Element.maxLevel}{/if}</span>{/if}</div></div>
		{if $ID == 135}
		<div class="build-card-meta mail-round">{$LNG.bd_post_mail_round}</div>
		{if $postMailGauge !== null}
		<div class="build-card-action mail-progress" style="border:1px solid #000; background-color:rgba(200, 0, 0, 1);">
			{if $Element.level >= 255}
			<span>{$LNG.bd_maxlevel}</span>
			{else}
			<div class="mail-progress-label">
				<span>{$LNG.bd_lvl} {$Element.level + 1}</span>
				<strong>{$postMailRemaining|number}&nbsp;MN</strong>
			</div>
			<div class="mail-progress-track" role="progressbar" aria-label="{$LNG.bd_lvl|escape} {$Element.level + 1}" aria-valuenow="{$postMailGauge}" aria-valuemin="0" aria-valuemax="100">
				<span style="width:{$postMailGauge}%"></span>
			</div>
			{/if}
		</div>
		{/if}
		{else}
		<div class="build-card-time">{$LNG.fgf_time}:<span style="float:right;">{$Element.elementTime|time}</span></div>
		<div class="build-card-meta">
			<div class="build-card-costs" style="; height:100px; text-align:right;" >
					<span>{foreach $Element.costResources as $RessID => $RessAmount}
					<b><span style="color:{if $Element.costOverflow[$RessID] == 0}lime{else}red{/if}">{$RessAmount|number:($RessID == 921)}</span></b> <img src="{$dpath}images/{$RessID}.png" alt="{$LNG.tech.{$RessID}}" width="20" height="20"><br>
					{/foreach}</span>
					</div>
			{if $Element.level > 0 && $buildSub == 3}<div class="build-card-subwrap"><span class="build-card-sub"><span class="build-card-sub-full">{$LNG.bd_lvl}</span><span class="build-card-sub-short">{$LNG.bd_lvl_short}</span> {$Element.level}{if $Element.maxLevel != 255 && $ID != 135}/{$Element.maxLevel}{/if}</span></div>{/if}
		</div>
						<div class="build-card-destroy" style="position:absolute;  top:156px; left:0px;">		{if $Element.level > 0 && $Element.levelToBuild > 0 && !$Element.locked}
							{if $ID == 43}<a href="#" onclick="return Dialog.info({$ID})">{$LNG.bd_jump_gate_action}</a>{/if}
							{if ($ID == 44 && !$HaveMissiles) ||  $ID != 44}<div style="background:url('{$dpath}pic/abort.svg?v={$REV}') no-repeat; background-size:16px 16px; width:16px; height:16px; " class="tooltip_sticky" data-tooltip-content="
								{* Start Destruction Popup *}
								<div style='width:300px'>
									<div>
										<th colspan='2'>{$LNG.bd_price_for_destroy} {$LNG.tech.{$ID}} {$Element.level}</th>
									</div>
									{foreach $Element.destroyResources as $ResType => $ResCount}
									<div>
										{$LNG.tech.{$ResType}}
										<span style='color:{if empty($Element.destroyOverflow[$ResType])}lime{else}red{/if}'>{$ResCount|number:($ResType == 921)}</span>
									</div>
									{/foreach}
									<div>
										{$LNG.bd_destroy_time}
										{$Element.destroyTime|time}
									</div>
									<div>

										{if $Element.busy || !$CanBuildElement || !$Element.destroyBuyable}
											<div class='build-card-action' style='background-color:rgba(200, 0, 0, 1)'><div>
												{if $Element.busy}{$LNG.bd_working}
												{elseif !$CanBuildElement}{$queueFullMessage}
												{else}{buildingRemaining overflow=$Element.destroyOverflow}{/if}
											</div></div>
										{else}
											<form action='game.php?page=buildings' method='post' class='build_form'>
												<input type='hidden' name='cmd' value='destroy'>
												<input type='hidden' name='building' value='{$ID}'>
												<button type='submit' class='build_submit onlist'>{$LNG.bd_dismantle}</button>
											</form>
										{/if}
										
									</div>
								</div>
								{* End Destruction Popup *}
								"></div>{/if}
						{else}
							&nbsp;
						{/if}	
</div>						
<div class="build-card-action" style="text-align:center; border:1px solid #000; border-radius: 5px; height:34px;
					{if $Element.maxLevel == $Element.levelToBuild}
						 background-color: rgba(200, 0, 0, 1);"><span style="color:#fff">{$LNG.bd_maxlevel}</span>
					{elseif $Element.busy}
						 background-color: rgba(200, 0, 0, 1);"><span style="color:#fff">{$LNG.bd_working}</span>
					{elseif $Element.locked}
						 background-color: rgba(200, 0, 0, 1);"><a href="#" onclick="return Dialog.info({$ID})" style="color:#fff">{$LNG.of_reqs_missing}</a>
					{else}
						{if $RoomIsOk}
							{if $CanBuildElement && $Element.buyable}
							 background:green;"><form action="game.php?page=buildings" method="post" class="build_form">
								<input type="hidden" name="cmd" value="insert">
								<input type="hidden" name="building" value="{$ID}">
								<button type="submit" class="build_submit" style="color:#fff; font-weight:bold; ">{if $Element.level == 0}{$LNG.bd_build}{else}{$LNG.bd_build_next_level}{$Element.levelToBuild + 1}{/if}</button>
							</form>
							{else}
							background-color: rgba(200, 0, 0, 1);"><span style="color:#fff">{if $Element.level == 0}{$LNG.bd_build}{else}{$LNG.bd_build_next_level}{$Element.levelToBuild + 1}{/if}</span>
							{/if}
						{else}
						background-color: rgba(200, 0, 0, 1);"><span style="color:#fff">{$LNG.bd_no_more_fields}</span>
						{/if}
					{/if}
										
</div>
		{/if}
	</div>
	{/foreach}
</div>
{/block}
{block name="script" append}
    {* With a queue, ShowBuildingsPage already loads buildlist.js: only load it here when the queue is empty, so queueform.js can start the countdown after an update. *}
    {if empty($Queue)}
    <script src="scripts/game/buildlist.js?v={$REV}"></script>
    {/if}
    <script src="scripts/game/queueform.js?v={$REV}"></script>
{/block}
