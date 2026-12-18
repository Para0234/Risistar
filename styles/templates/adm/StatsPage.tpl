{include file="overall_header.tpl"}
{if $statsError}<p role="alert">{$statsError|escape}</p>{elseif $statsNotice}<p role="status">{$statsNotice|escape}</p>{/if}
<form method="post" action="">
	<input type="hidden" name="token" value="{$statsToken}">
	<table width="80%" border="0" cellpadding="1">
    <tr>
      <th colspan="2">{$cs_title}</th>
    </tr>
	<tr>
      <td>{$cs_point_per_resources_used} ({$cs_resources})</td>
      <td><input type="text" name="stat_settings" value="{$stat_settings}"></td>
    </tr>
    <tr>
      <td>{$LNG.cs_access_lvl}</td>
      <td>{html_options name=stat_level options=$LNG.cs_rank_levels selected=$stat_level}</td>
    </tr>
    <tr><th colspan="2">{$LNG.cs_rank_visibility}</th></tr>
    {foreach $roleSettings as $key => $value}
    <tr>
      <td>{$LNG[$key]}</td>
      <td>{html_options name=$key options=$LNG.cs_rank_display selected=$value}</td>
    </tr>
    {/foreach}
    <tr>
      <td colspan="2"><input type="submit" value="{$cs_save_changes}"></td>
    </tr>
  </table>
</form>
<form method="post" action="">
	<input type="hidden" name="token" value="{$statsToken}">
	<table width="80%">
		<tr><th colspan="2">{$LNG.cs_draw_title|default:'Prize draw · Player ranking'|escape}</th></tr>
		<tr>
			<td><label for="draw-points">{$LNG.cs_draw_points|default:'Minimum points'|escape}</label></td>
			<td><input type="number" inputmode="numeric" name="points" id="draw-points" min="1" max="{$drawLimit}" required value="{$drawPoints|escape}"></td>
		</tr>
		<tr>
			<td><label for="draw-date">{$LNG.cs_draw_date|default:'Draw date'|escape}</label></td>
			<td><input type="date" name="date" id="draw-date" min="{$drawToday}" required value="{$drawDate|escape}"></td>
		</tr>
		<tr><td colspan="2">{$LNG.cs_draw_hint|default:'Shown once three players qualify, through the draw date. No automatic rewards.'|escape}</td></tr>
		<tr><td colspan="2">
			<button type="submit" name="draw" value="save">{$cs_save_changes}</button>
			{if $drawPoints}<button type="submit" name="draw" value="disable" formnovalidate>{$LNG.cs_draw_disable|default:'Disable'|escape}</button>{/if}
		</td></tr>
	</table>
</form>
{include file="overall_footer.tpl"}