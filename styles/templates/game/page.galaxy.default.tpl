{block name="title" prepend}{$LNG.lm_galaxy}{/block}
{block name="content"}
<div class="galaxy-page">
	<form action="?page=galaxy" method="post" id="galaxy_form" data-coord-quick="galaxy">
	<input type="hidden" id="auto" value="dr">
	<div class="galaxy-nav">
		<div class="galaxy-nav-fields">
			<div class="galaxy-nav-group is-galaxy">
				<span class="galaxy-nav-label">{$LNG.gl_galaxy}</span>
				<div class="galaxy-nav-step">
					<button type="button" class="galaxy-nav-arrow" name="galaxyLeft" aria-label="{$LNG.gl_galaxy} -1" onclick="galaxy_submit('galaxyLeft')"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M10 3L5 8l5 5"/></svg></button>
					<input type="text" name="galaxy" value="{$galaxy}" size="5" maxlength="3" tabindex="1" inputmode="numeric" aria-label="{$LNG.gl_galaxy}">
					<button type="button" class="galaxy-nav-arrow" name="galaxyRight" aria-label="{$LNG.gl_galaxy} +1" onclick="galaxy_submit('galaxyRight')"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M6 3l5 5-5 5"/></svg></button>
				</div>
			</div>
			<div class="galaxy-nav-group is-system">
				<span class="galaxy-nav-label">{$LNG.gl_solar_system}</span>
				<div class="galaxy-nav-step">
					<button type="button" class="galaxy-nav-arrow" name="systemLeft" aria-label="{$LNG.gl_solar_system} -1" onclick="galaxy_submit('systemLeft')"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M10 3L5 8l5 5"/></svg></button>
					<input type="text" name="system" value="{$system}" size="5" maxlength="3" tabindex="2" inputmode="numeric" aria-label="{$LNG.gl_solar_system}">
					<button type="button" class="galaxy-nav-arrow" name="systemRight" aria-label="{$LNG.gl_solar_system} +1" onclick="galaxy_submit('systemRight')"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M6 3l5 5-5 5"/></svg></button>
				</div>
			</div>
		</div>
		<div class="galaxy-nav-show">
			<input type="text" class="coord-quick is-hidden" placeholder="{$LNG.coord_quick_placeholder}" autocomplete="off" spellcheck="false" aria-label="{$LNG.coord_quick_title}">
			<button type="button" class="coord-quick-toggle" title="{$LNG.coord_quick_title}" data-label="{$LNG.coord_quick}" data-label-back="{$LNG.coord_quick_back}">{$LNG.coord_quick}</button>
			<input type="submit" class="galaxy-nav-submit" value="{$LNG.gl_show}">
		</div>
	</div>
	</form>
	{if $action == 'sendMissle'}
	<form action="?page=fleetMissile" method="post" class="galaxy-missile">
	<input type="hidden" name="galaxy" value="{$galaxy}">
	<input type="hidden" name="system" value="{$system}">
	<input type="hidden" name="planet" value="{$planet}">
	<input type="hidden" name="type" value="{$type}">
	<div class="galaxy-missile-title">{$LNG.gl_missil_launch} <span class="galaxy-missile-coord">[{$galaxy}:{$system}:{$planet}]</span></div>
	<div class="galaxy-missile-body">
		<label class="galaxy-missile-field is-count"><span>{$missile_count}</span> <input type="text" name="SendMI" size="2" maxlength="7" inputmode="numeric"></label>
		<label class="galaxy-missile-field is-target"><span>{$LNG.gl_objective}</span> {html_options name=Target options=$missileSelector}</label>
		<input type="submit" class="galaxy-missile-send" value="{$LNG.gl_missil_launch_action}">
	</div>
	</form>
    {/if}
	<div class="table-scroll">
	<table class="table569 galaxy-table">
    <tr class="galaxy-title">
		<th colspan="8">{$LNG.gl_solar_system} {$galaxy}:{$system}</th>
	</tr>
	<tr class="galaxy-cols">
		<th>{$LNG.gl_pos}</th>
		<th aria-label="{$LNG.gl_planet}"></th>
		<th>{if $activityInReports}{$LNG.gl_name}{else}{$LNG.gl_name_activity}{/if}</th>
		<th>{$LNG.gl_moon}</th>
		<th>{$LNG.gl_debris}</th>
		<th>{$LNG.gl_player_estate}</th>
		<th>{$LNG.gl_alliance}</th>
		<th>{$LNG.gl_actions}</th>
	</tr>
    {for $planet=1 to $max_planets}
	{if !isset($GalaxyRows[$planet])}
		{$rowClass = 'galaxy-row is-empty'}
	{elseif $GalaxyRows[$planet] === false}
		{$rowClass = 'galaxy-row is-destroyed'}
	{else}
		{$rowClass = 'galaxy-row'}
	{/if}
	<tr class="{$rowClass}" id="galaxy-pos-{$planet}">
    {if !isset($GalaxyRows[$planet])}
		<td class="galaxy-pos">
			<a href="?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=1&amp;target_mission=7">{$planet}</a>
		</td>
        <td class="galaxy-planet"></td>
        <td class="galaxy-name"></td>
        <td class="galaxy-moon"></td>
        <td class="galaxy-debris"></td>
        <td class="galaxy-player"></td>
        <td class="galaxy-ally"></td>
        <td class="galaxy-actions"></td>
    {elseif $GalaxyRows[$planet] === false}
		<td class="galaxy-pos">
			{$planet}
		</td>
        <td class="galaxy-planet"></td>
        <td class="galaxy-name">{$LNG.gl_planet_destroyed}</td>
        <td class="galaxy-moon"></td>
        <td class="galaxy-debris"></td>
        <td class="galaxy-player"></td>
        <td class="galaxy-ally"></td>
        <td class="galaxy-actions"></td>
    {else}
		<td class="galaxy-pos">
			{$planet}
		</td>
        {$currentPlanet = $GalaxyRows[$planet]}
		<td class="galaxy-planet">
			<a class="tooltip_sticky" data-tooltip-content="<div class='gtip'><div class='gtip-head'>{if stripos($currentPlanet.planet.name, $LNG.gl_planet) !== 0}{$LNG.gl_planet} {/if}{$currentPlanet.planet.name} <span class='gtip-coord'>[{$galaxy}:{$system}:{$planet}]</span></div><div class='gtip-body'><img class='gtip-img planet-sphere{if $currentPlanet.planet.turned} sphere-v{$currentPlanet.planet.id % 4}{/if}' src='{$dpath}planeten/small/s_{$currentPlanet.planet.image}.png?v={$REV}' height='56' width='56' alt=''><div class='gtip-actions'>{if $currentPlanet.missions.6}<a href='javascript:doit(6,{$currentPlanet.planet.id});'>{$LNG["type_mission_6"]}</a>{/if}{if $currentPlanet.planet.phalanx}<a href='javascript:OpenPopup(&quot;?page=phalanx&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=1&quot;, &quot;&quot;, 640, 510);'>{$LNG.gl_phalanx}</a>{/if}{if $currentPlanet.missions.1}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=1&amp;target_mission=1'>{$LNG["type_mission_1"]}</a>{/if}{if $currentPlanet.missions.5}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=1&amp;target_mission=5'>{$LNG["type_mission_5"]}</a>{/if}{if $currentPlanet.missions.4}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=1&amp;target_mission=4'>{$LNG["type_mission_4"]}</a>{/if}{if $currentPlanet.missions.3}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=1&amp;target_mission=3'>{$LNG["type_mission_3"]}</a>{/if}{if $currentPlanet.missions.10}<a href='?page=galaxy&amp;action=sendMissle&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}'>{$LNG["type_mission_10"]}</a>{/if}</div></div></div>">
				<img class="planet-sphere sphere-size-{$currentPlanet.planet.size}{if $currentPlanet.planet.turned} sphere-v{$currentPlanet.planet.id % 4}{/if}" src="{$dpath}planeten/small/s_{$currentPlanet.planet.image}.png?v={$REV}" height="30" width="30" alt="">
			</a>
		</td>
		<td class="galaxy-name"><span class="galaxy-name-text">{$currentPlanet.planet.name}</span> {$currentPlanet.lastActivity}</td>
		<td class="galaxy-moon">
			{if $currentPlanet.moon && $currentPlanet.moon.arrival}
			<a class="tooltip_sticky" data-tooltip-content="<div class='gtip'><div class='gtip-head'>{$currentPlanet.moon.name}</div><div class='gtip-body'><div class='gtip-side'><div class='gtip-stat'><span>{$LNG.gl_moon_arrives_in}</span><b>{$currentPlanet.moon.arrival}</b></div>{if $currentPlanet.moon.owner}<div class='gtip-stat'><span>{$LNG.gl_player}</span><b>{$currentPlanet.moon.owner}</b></div>{/if}</div></div></div>">
				<img class="planet-sphere sphere-size-{$currentPlanet.moon.size}" src="{$dpath}planeten/small/s_{$currentPlanet.moon.image}.png?v={$REV}" height="22" width="22" alt="{$currentPlanet.moon.name}">
			</a>
			{elseif $currentPlanet.moon}
			<a class="tooltip_sticky" data-tooltip-content="<div class='gtip'><div class='gtip-head'>{if stripos($currentPlanet.moon.name, $LNG.gl_moon) !== 0}{$LNG.gl_moon} {/if}{$currentPlanet.moon.name} <span class='gtip-coord'>[{$galaxy}:{$system}:{$planet}]</span></div><div class='gtip-body'><img class='gtip-img planet-sphere{if $currentPlanet.moon.turned} sphere-v{$currentPlanet.moon.id % 4}{/if}' src='{$dpath}planeten/small/s_{$currentPlanet.moon.image}.png?v={$REV}' height='56' width='56' alt=''><div class='gtip-side'>{if $currentPlanet.moon.owner}<div class='gtip-stat'><span>{$LNG.gl_player}</span><b>{$currentPlanet.moon.owner}</b></div>{/if}<div class='gtip-stat'><span>{$LNG.gl_diameter}</span><b>{$currentPlanet.moon.diameter|number} km</b></div><div class='gtip-actions'>{if $currentPlanet.moon.missions.6}<a href='javascript:doit(6,{$currentPlanet.moon.id});'>{$LNG["type_mission_6"]}</a>{/if}{if $currentPlanet.moon.missions.1}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=3&amp;target_mission=1'>{$LNG["type_mission_1"]}</a>{/if}{if $currentPlanet.moon.missions.5}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=3&amp;target_mission=5'>{$LNG["type_mission_5"]}</a>{/if}{if $currentPlanet.moon.missions.4}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=3&amp;target_mission=4'>{$LNG["type_mission_4"]}</a>{/if}{if $currentPlanet.moon.missions.3}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=3&amp;target_mission=3'>{$LNG["type_mission_3"]}</a>{/if}{if $currentPlanet.moon.missions.9}<a href='?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=3&amp;target_mission=9'>{$LNG["type_mission_9"]}</a>{/if}{if $currentPlanet.moon.missions.10}<a href='?page=galaxy&amp;action=sendMissle&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;type=3'>{$LNG["type_mission_10"]}</a>{/if}</div></div></div></div>">
				<img class="planet-sphere sphere-size-{$currentPlanet.moon.size}{if $currentPlanet.moon.turned} sphere-v{$currentPlanet.moon.id % 4}{/if}" src="{$dpath}planeten/small/s_{$currentPlanet.moon.image}.png?v={$REV}" height="22" width="22" alt="{$currentPlanet.moon.name}">
			</a>
			{/if}
		</td>
		<td class="galaxy-debris">
        {if $currentPlanet.debris}
			{$debrisAmount = $currentPlanet.debris.metal + $currentPlanet.debris.crystal}{if $debrisAmount < 10000}{$debrisSize = 1}{elseif $debrisAmount < 100000}{$debrisSize = 2}{elseif $debrisAmount < 1000000}{$debrisSize = 3}{elseif $debrisAmount < 5000000}{$debrisSize = 4}{else}{$debrisSize = 5}{/if}
			<a class="tooltip_sticky" data-tooltip-content="<div class='gtip'><div class='gtip-head'>{$LNG.gl_debris_field} <span class='gtip-coord'>[{$galaxy}:{$system}:{$planet}]</span></div><div class='gtip-body'><img class='gtip-img' src='{$dpath}planeten/debris_{$debrisSize}.png?v={$REV}' height='56' width='56' alt=''><div class='gtip-side'><div class='gtip-stat'><span>{$LNG.tech.901}</span><b>{$currentPlanet.debris.metal|number}</b></div><div class='gtip-stat'><span>{$LNG.tech.902}</span><b>{$currentPlanet.debris.crystal|number}</b></div>{if $currentPlanet.missions.8}<div class='gtip-actions'><a href='javascript:doit(8, {$currentPlanet.planet.id});'>{$LNG["type_mission_8"]}</a></div>{/if}</div></div></div>">
			<img class="galaxy-debris-{$debrisSize}" src="{$dpath}planeten/debris_{$debrisSize}.png?v={$REV}" height="22" width="22" alt="">
			</a>
        {/if}
		</td>
		<td class="galaxy-player">
			{if $currentPlanet.user}
			<a href="#" class="galaxy-player-link" onclick="return Dialog.Playercard({$currentPlanet.user.id});">
				<span class="{foreach $currentPlanet.user.class as $class}{if !$class@first} {/if}galaxy-username-{$class}{/foreach} galaxy-username">{$currentPlanet.user.username}</span>

				{if !empty($currentPlanet.user.class)}
				<span class="galaxy-player-tags">({foreach $currentPlanet.user.class as $class}{if !$class@first}&nbsp;{/if}<span class="galaxy-short-{$class} galaxy-short">{$ShortStatus.$class}</span>{/foreach})</span>
				{/if}
			</a>
			{/if}
		</td>
		<td class="galaxy-ally">
			{if $currentPlanet.alliance}
			<a href="?page=alliance&amp;mode=info&amp;id={$currentPlanet.alliance.id}" class="galaxy-ally-link" title="{$currentPlanet.alliance.name}">
				<span class="{foreach $currentPlanet.alliance.class as $class}{if !$class@first} {/if}galaxy-alliance-{$class}{/foreach} galaxy-alliance">{$currentPlanet.alliance.tag}</span>
			</a>
			{/if}
		</td>
		<td class="galaxy-actions">
			{if $currentPlanet.action}
				{if $currentPlanet.action.esp}
				<a href="javascript:doit(6,{$currentPlanet.planet.id},{$spyShips|json|escape:'html'})" title="{$LNG.gl_spy}" aria-label="{$LNG.gl_spy}">
					<span class="rs-icon rs-icon-spy" aria-hidden="true"></span>
				</a>{/if}
				{if $currentPlanet.action.message}
				<a href="#" onclick="return Dialog.PM({$currentPlanet.user.id})" title="{$LNG.write_message}" aria-label="{$LNG.write_message}">
					<span class="rs-icon rs-icon-message" aria-hidden="true"></span>
				</a>{/if}
				{if $currentPlanet.action.buddy}
                <a href="#" onclick="return Dialog.Buddy({$currentPlanet.user.id})" title="{$LNG.gl_buddy_request}" aria-label="{$LNG.gl_buddy_request}">
					<span class="rs-icon rs-icon-buddy" aria-hidden="true"></span>
				</a>{/if}
				{if $currentPlanet.action.missle}<a href="?page=galaxy&amp;action=sendMissle&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;type=1" title="{$LNG.gl_missile_attack}" aria-label="{$LNG.gl_missile_attack}">
					<span class="rs-icon rs-icon-missile" aria-hidden="true"></span>
				</a>{/if}
			{/if}
			{if $currentPlanet.planet.phalanx}<a class="textForBlind" href="#" onclick="OpenPopup('?page=phalanx&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$planet}&amp;planettype=1','',640,510);return false;"><span>{$LNG.gl_phalanx}</span></a>{/if}
		</td>
	{/if}
	</tr>
	{/for}
	<tr class="galaxy-foot galaxy-expe" id="galaxy-pos-{$max_planets + 1}" onclick="if (event.target.tagName !== 'A') this.querySelector('a').click();">
		<td class="galaxy-pos">{$max_planets + 1}</td>
		<td class="galaxy-out" colspan="7"><a href="?page=fleetTable&amp;galaxy={$galaxy}&amp;system={$system}&amp;planet={$max_planets + 1}&amp;planettype=1&amp;target_mission=15">{$LNG.gl_out_space}</a></td>
	</tr>
	<tr class="galaxy-foot">
		<td colspan="6">({$planetcount})</td>
		<td colspan="2">
			<a class="tooltip" data-tooltip-content="<div class='gtip gtip-text gtip-legend'><div class='gtip-head'>{$LNG.gl_legend}</div><div class='gtip-list'><div class='gtip-stat'><span>{$LNG.gl_strong_player}</span><b class='galaxy-short-strong'>{$LNG.gl_short_strong}</b></div><div class='gtip-stat'><span>{$LNG.gl_week_player}</span><b class='galaxy-short-noob'>{$LNG.gl_short_newbie}</b></div><div class='gtip-stat'><span>{$LNG.gl_vacation}</span><b class='galaxy-short-vacation'>{$LNG.gl_short_vacation}</b></div><div class='gtip-stat'><span>{$LNG.gl_banned}</span><b class='galaxy-short-banned'>{$LNG.gl_short_ban}</b></div><div class='gtip-stat'><span>{$LNG.gl_inactive_seven}</span><b class='galaxy-short-inactive'>{$LNG.gl_short_inactive}</b></div><div class='gtip-stat'><span>{$LNG.gl_inactive_twentyeight}</span><b class='galaxy-short-longinactive'>{$LNG.gl_short_long_inactive}</b></div></div></div>">{$LNG.gl_legend}</a>
		</td>
	</tr>
	<tr class="galaxy-foot">
		<td colspan="3"><span id="missiles">{$currentmip|number}</span> {$LNG.gl_avaible_missiles}</td>
		<td colspan="5"><span id="slots">{$maxfleetcount}</span>/{$fleetmax} {$LNG.gl_fleets}</td>
	</tr>
	<tr class="galaxy-foot">
		<td colspan="3">
			<span id="elementID210">{$spyprobes|number}</span> {$LNG.gl_avaible_spyprobes}
		</td>
		<td colspan="3">
			<span id="elementID209">{$recyclers|number}</span> {$LNG.gl_avaible_recyclers}
		</td>
		<td colspan="2">
			<span id="elementID219">{$grecyclers|number}</span> {$LNG.gl_avaible_grecyclers}
		</td>
	</tr>
	<tr class="galaxy-status" id="fleetstatusrow">
		<th colspan="8">{$LNG.cff_fleet_target}</th>
	</tr>
	</table>
	</div>
	<script type="text/javascript">
		status_ok		= '{$LNG.gl_ajax_status_ok}';
		status_fail		= '{$LNG.gl_ajax_status_fail}';
		MaxFleetSetting = {$settings_fleetactions};
	</script>
</div>
{/block}
