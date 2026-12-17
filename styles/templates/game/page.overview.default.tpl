
{block name="title" prepend}{$LNG.lm_overview}{/block}
{block name="script" append}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<audio controls>
  <source src="/styles/theme/Dieu.ogg" type="audio/ogg">
Your browser does not support the audio element.
</audio>

<table class="table519 overview-table rs-panel rs-panel-kv">
	<tr>
		<th colspan="3"><div class="ov-head"><span><a href="#" onclick="return Dialog.PlanetAction();" title="{$LNG.ov_planetmenu}">{$LNG["type_planet_{$planet_type}"]} "<span class="planetname">{$planetname}</span>"</a>{if $defaultName}<a href="#" class="ov-rename" onclick="return Dialog.PlanetAction();">{$LNG.ov_planet_rename}</a>{/if}</span><a href="#" class="ov-owner" onclick="return Dialog.Playercard({$userid});" title="{$LNG.lm_playercard}">{$username}</a></div></th>
	</tr>
	{if $messages}
	<tr>
		<td colspan="3"><a href="?page=messages">{$messages}</a></td>
	</tr>
	{/if}
	<tr>
		<td>{$LNG.ov_server_time}</td>
		<td colspan="2" class="servertime">{$servertime}</td>
	</tr>
	{if $is_news}
	<tr>
		<td>{$LNG.ov_news}</td><td colspan="2">{$news}</td>
	</tr>
	{/if}
	{if !empty($chatOnline)}
	<tr>
		<td style="white-space: nowrap;">{$LNG.ov_chat_online}</td>
		<td colspan="2">{foreach $chatOnline as $Name}{if !$Name@first},&nbsp;{/if}<a href="?page=chat">{$Name}</a>{/foreach}</td>
	</tr>
	{/if}
	{if $teamspeakData !== false}
	<tr>
		<td>{$LNG.ov_teamspeak}</td>
		<td colspan="3">{if $teamspeakData.error}{$teamspeakData.error}{else}<a href="{$teamspeakData.url}">{$LNG.ov_teamspeak_connect}</a> &bull; {$LNG.ov_teamspeak_online}: {$teamspeakData.current}/{$teamspeakData.max}{/if}</td>
	</tr>
	{/if}
	<tr>
		<th colspan="3">{$LNG.ov_events}</th>
	</tr>
	{foreach $fleets as $index => $fleet}
	<tr>
		<td id="fleettime_{$index}" class="fleets" data-fleet-end-time="{$fleet.returntime}" data-fleet-time="{$fleet.resttime}">{pretty_fly_time({$fleet.resttime})}</td>
		<td colspan="2">{$fleet.text}</td>
	</tr>
	{/foreach}
	<tr>
		<td colspan="3" class="ov-planet-wrap">
			<div class="ov-planet-row">
				<div class="ov-planet-col ov-planet-moon">{if $Moon}<a href="game.php?page=overview&amp;cp={$Moon.id}&amp;re=0" title="{$Moon.name}"><img class="planet-sphere sphere-v{$Moon.id % 4}" src="{$dpath}planeten/small/s_{$Moon.image}.png?v={$REV}" height="50" width="50" alt="{$Moon.name} ({$LNG.fcm_moon})"></a><br>{$Moon.name} ({$LNG.fcm_moon}){else}&nbsp;{/if}</div>
				<div class="ov-planet-col ov-planet-current">
					<img class="ov-planet-image" src="{$dpath}planeten/{$planetimage}.jpg?v={$REV}" height="200" width="200" alt="{$planetname}">
					<br>{if $buildInfo.buildings}{$LNG.tech[$buildInfo.buildings['id']]} ({$buildInfo.buildings['level']})<br><div class="timer" data-time="{$buildInfo.buildings['timeleft']}">{$buildInfo.buildings['starttime']}</div>{else}{$LNG.ov_free}{/if}{*
					<br>{if $buildInfo.tech}{$LNG.tech[$buildInfo.tech['id']]} ({$buildInfo.tech['level']})<br><div class="timer" data-time="{$buildInfo.tech['timeleft']}">{$buildInfo.tech['starttime']}</div>{else}{$LNG.ov_free}{/if}
					<br>{if $buildInfo.fleet}{$LNG.tech[$buildInfo.fleet['id']]} ({$buildInfo.fleet['level']})<br><div class="timer" data-time="{$buildInfo.fleet['timeleft']}">{$buildInfo.fleet['starttime']}</div>{else}{$LNG.ov_free}{/if}*}
				</div>
				<div class="ov-planet-col ov-planet-colonies">
				{if $AllPlanets}
				<table id="planetList">
					{foreach $AllPlanets as $PlanetRow}
					{if ($PlanetRow@iteration % $themeSettings.PLANET_ROWS_ON_OVERVIEW) === 1}<tr style="height:20px;">{/if}
					<td class="transparent">{$PlanetRow.name}<br><a href="game.php?page=overview&amp;cp={$PlanetRow.id}" title="{$PlanetRow.name}"><img class="planet-sphere sphere-v{$PlanetRow.id % 4}" src="{$dpath}planeten/small/s_{$PlanetRow.image}.png?v={$REV}" width="88" height="88" alt="{$PlanetRow.name}"></a><br>{$PlanetRow.build}</td>
					{if $PlanetRow@last && $PlanetRow@total > 1 && ($PlanetRow@iteration % $themeSettings.PLANET_ROWS_ON_OVERVIEW) !== 0}
					{$to = $themeSettings.PLANET_ROWS_ON_OVERVIEW - ($PlanetRow@iteration % $themeSettings.PLANET_ROWS_ON_OVERVIEW)}
					{for $foo=1 to $to}
					<td class="transparent">&nbsp;</td>
					{/for}
					{/if}
					{if ($PlanetRow@iteration % $themeSettings.PLANET_ROWS_ON_OVERVIEW) === 0}</tr>{/if}
					{/foreach}
				</table>
				{else}&nbsp;{/if}
				</div>
			</div>
		</td>
	</tr>
	<tr>
		<td>{$LNG.ov_diameter}</td>
		<td colspan="2">{$planet_diameter} {$LNG.ov_distance_unit} (<a title="{$LNG.ov_developed_fields}">{$planet_field_current}</a> / <a title="{$LNG.ov_max_developed_fields}">{$planet_field_max}</a> {$LNG.ov_fields})</td>
	</tr>
	<tr>
		<td>{$LNG.ov_temperature}</td>
		<td colspan="2">{$LNG.ov_aprox} {$planet_temp_min}{$LNG.ov_temp_unit} {$LNG.ov_to} {$planet_temp_max}{$LNG.ov_temp_unit}</td>
	</tr>
	<tr>
		<td>{$LNG.ov_position}</td>
		<td colspan="2"><a href="game.php?page=galaxy&amp;galaxy={$galaxy}&amp;system={$system}">[{$galaxy}:{$system}:{$planet}]</a></td>
	</tr>
	{if $moonMove}
	<tr>
		<td>{$LNG.cm_move}</td>
		<td colspan="2">{if $moonMove.arrival}{$LNG.gl_moon_arrival}&nbsp;: {$moonMove.arrival}{elseif $moonMove.targets || $moonMove.typed}{if $moonMove.targets}<select id="moon-target">{foreach $moonMove.targets as $stop}<option value="{$stop.id}">[{$stop.galaxy}:{$stop.system}:{$stop.planet}] {$stop.name}</option>{/foreach}</select> {/if}{if $moonMove.typed}<span class="moon-coords"><input type="number" id="moon-galaxy" min="1" aria-label="{$LNG.gl_galaxy}">:<input type="number" id="moon-system" min="1" aria-label="{$LNG.gl_solar_system}">:<input type="number" id="moon-planet" min="1" aria-label="{$LNG.gl_planet}"></span> {/if}<input type="button" value="{$LNG.cm_move_button}" onclick="moveMoon()">{else}{$LNG.cm_no_target}{/if}</td>
	</tr>
	{/if}
	<tr>
		<td>{$LNG.ov_points}</td>
		<td colspan="2">{$rankInfo}</td>
	</tr>
	{if $ref_active}
	<tr>
		<th colspan="3"><label for="referral">{$LNG.ov_reflink}</label></th>
	</tr>
	<tr>
		<td colspan="3"><input id="referral" type="text" value="{$path}index.php?ref={$userid}" readonly="readonly" style="width:450px;" /></td>
	</tr>
	{foreach $RefLinks as $RefID => $RefLink}
	<tr>
		<td colspan="2"><a href="#" onclick="return Dialog.Playercard({$RefID}, '{$RefLink.username}');">{$RefLink.username}</a></td>
		<td>{{$RefLink.points|number}} / {$ref_minpoints|number}</td>
	</tr>
	{foreachelse}
	<tr>
		<td colspan="3">{$LNG.ov_noreflink}</td>
	</tr>
	{/foreach}
	{/if}
</table>
{/block}
{block name="script" append}
    <script src="scripts/game/overview.js?v={$REV}"></script>
	{/block}

