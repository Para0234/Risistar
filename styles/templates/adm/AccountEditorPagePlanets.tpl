{include file="overall_header.tpl"}
{include file="EditorAssets.tpl"}
<form class="ed" action="" method="post">
<input type="hidden" name="token" value="{$adm_token}">
	<a href="?page=accounteditor">‹ {$LNG.ad_back_to_menu}</a>
	<h2>{$LNG.ad_pla_title}</h2>
	{include file="EditorTarget.tpl" slot="id" caption=$LNG.input_id_p_m}
	<table data-for="id"><tr>
	<td>{$LNG.ad_pla_edit_name}</td>
	<td><input name="name" type="text" size="20"></td>
</tr><tr>
	<td>{$LNG.ad_pla_edit_diameter}</td>
	<td><input name="diameter" type="text" size="5"></td>
</tr><tr>
	<td>{$LNG.ad_pla_edit_fields}</td>
	<td><input name="fields" type="text" size="5"></td>
</tr><tr>
	<td>{$LNG.ad_pla_delete_b}</td>
	<td><input name="0_buildings" type="checkbox"></td>
</tr><tr>
	<td>{$LNG.ad_pla_delete_s}</td>
	<td><input name="0_ships" type="checkbox"></td>
</tr><tr>
	<td>{$LNG.ad_pla_delete_d}</td>
	<td><input name="0_defenses" type="checkbox"></td>
</tr><tr>
	<td>{$LNG.ad_pla_delete_hd}</td>
	<td><input name="0_c_hangar" type="checkbox"></td>
</tr><tr>
	<td>{$LNG.ad_pla_delete_cb}</td>
	<td><input name="0_c_buildings" type="checkbox"></td>
</tr><tr>
	<td><a href="#" class="ed-tip" data-tooltip-content="La lune suivra la planète.">{$LNG.ad_pla_change_p}</a></td>
	<td><input name="change_position" type="checkbox" class="ed-tip" data-tooltip-content="Modifier les coordonnées">
	<input name="g" type="text" size="1" maxlength="1"> : <input name="s" type="text" size="3" maxlength="3"> : <input name="p" type="text" size="2" maxlength="2"></td>
</tr></table>
	{include file="EditorActions.tpl"}
</form>
{include file="overall_footer.tpl"}
