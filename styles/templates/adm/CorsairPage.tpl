{include file="overall_header.tpl"}

<div class="lair-cfg">
	{if !$enabled}<div class="errors">{$LNG.lairs_module_off}</div>{/if}
	{if $message}<div class="{if $error}errors{else}notice{/if}">{$message|escape}</div>{/if}

	<div class="card">
		<h2>{$LNG.cm_admin}</h2>
		<form method="post" action="?page=corsair">
		<input type="hidden" name="token" value="{$adm_token}">
		<input type="hidden" name="action" value="bastion">
		<table>
		<tr>
			<td class="label"><label for="cm-mobile-moons">{$LNG.cm_mobile_moons}</label></td>
			<td><input type="number" class="short" id="cm-mobile-moons" name="corsair_mobile_moons" value="{$moonSettings.corsair_mobile_moons}" min="0" max="10" step="1" required></td>
		</tr>
		<tr>
			<td class="label"><label for="cm-mobile-chance">{$LNG.cm_mobile_chance}</label></td>
			<td><input type="number" class="short" id="cm-mobile-chance" name="mobile_moon_chance" value="{$moonSettings.mobile_moon_chance}" min="0" max="100" step="1" required> %
				<label><input type="checkbox" name="mobile_moon_respawn" value="1"{if $moonSettings.mobile_moon_respawn} checked{/if}> {$LNG.cm_respawns}</label></td>
		</tr>
		<tr>
			<td class="label"><label for="bastion-chance">{$LNG.cm_bastion_chance}</label></td>
			<td><input type="number" class="short" id="bastion-chance" name="bastion_chance" value="{$moonSettings.bastion_chance}" min="0" max="100" step="1" required> %
				<label><input type="checkbox" name="bastion_respawn" value="1"{if $moonSettings.bastion_respawn} checked{/if}> {$LNG.cm_respawns}</label></td>
		</tr>
		<tr>
			<td class="label"><label for="cm-trip">{$LNG.cm_trip_hours}</label></td>
			<td><input type="number" class="short" id="cm-trip" name="corsair_moon_trip" value="{$moonSettings.corsair_moon_trip}" min="1" max="168" step="1" required> h</td>
		</tr>
		<tr>
			<td class="label"><label for="cm-respawn">{$LNG.cm_respawn_hours}</label></td>
			<td><input type="number" class="short" id="cm-respawn" name="corsair_moon_respawn" value="{$moonSettings.corsair_moon_respawn}" min="1" max="168" step="1" required> h</td>
		</tr>
		<tr>
			<td class="label"><label for="cm-daily-corvettes">{$LNG.cm_daily_corvettes}</label></td>
			<td><input type="number" class="short" id="cm-daily-corvettes" name="corsair_daily_corvettes" value="{$moonSettings.corsair_daily_corvettes}" min="0" max="10000" step="1" required></td>
		</tr>
		<tr>
			<td class="label"><label for="cm-bash">{$LNG.cm_bash}</label></td>
			<td><input type="checkbox" id="cm-bash" name="corsair_bash" value="1"{if $moonSettings.corsair_bash} checked{/if}></td>
		</tr>
		<tr>
			<td class="label"><label for="moon-stops">{$LNG.cm_stops}</label></td>
			<td>{html_options name="corsair_moon_stops" id="moon-stops" class="wide" options=$moonStopsList selected=$moonStops}
				<input type="submit" value="{$LNG.cm_save}"{if !$enabled} disabled{/if}></td>
		</tr>
		</table>
		</form>
		{if $isAdmin}
		<form method="post" action="?page=corsair">
		<input type="hidden" name="token" value="{$adm_token}">
		<input type="hidden" name="action" value="corsair_account">
		<table>
		<tr>
			<td class="label"><label for="cs-name">{$LNG.cs_name}</label></td>
			<td><input type="text" id="cs-name" name="corsair_name" value="Onchbot" maxlength="32" required>
				<input type="submit" value="{$LNG.cs_create}"{if !$enabled} disabled{/if}></td>
		</tr>
		</table>
		</form>
		{/if}
		{if $corsairs}
		<form method="post" action="?page=corsair">
		<input type="hidden" name="token" value="{$adm_token}">
		<input type="hidden" name="action" value="add_moon">
		<table>
		<tr>
			<td class="label"><label for="cm-corsair">{$LNG.cm_owner}</label></td>
			<td>{html_options name="corsair" id="cm-corsair" class="wide" options=$corsairs}
				<input type="submit" value="{$LNG.cm_add}"{if !$enabled} disabled{/if}></td>
		</tr>
		</table>
		</form>
		{/if}
		<table>
		<tr><th>{$LNG.cm_moon}</th><th>{$LNG.lairs_coords}</th><th>{$LNG.cm_owner}</th><th>{$LNG.gl_moon_arrival}</th></tr>
		{foreach $corsairMoons as $moon}
		<tr>
			<td>{$moon.role}</td>
			<td>{$moon.coords}</td>
			<td>{$moon.owner|escape}</td>
			<td>{$moon.arrival|default:'-'}</td>
		</tr>
		{foreachelse}
		<tr><td colspan="4" class="muted">{$LNG.cm_none}</td></tr>
		{/foreach}
		</table>
	</div>
</div>
{include file="overall_footer.tpl"}
