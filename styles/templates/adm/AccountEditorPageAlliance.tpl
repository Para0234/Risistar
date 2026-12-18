{include file="overall_header.tpl"}
{include file="EditorAssets.tpl"}
<form class="ed" action="" method="post">
<input type="hidden" name="token" value="{$adm_token}">
	<a href="?page=accounteditor">‹ {$LNG.ad_back_to_menu}</a>
	<h2>{$LNG.ad_ally_title}</h2>
	{include file="EditorTarget.tpl" slot="id" caption=$LNG.input_id_ally}
	<table data-for="id"><tr>
	<td>{$LNG.ad_ally_change_id}&nbsp;{$LNG.ad_ally_user_id}</td>
	<td><input name="changeleader" type="text" size="5"></td>
</tr><tr>
	<td>{$LNG.ad_ally_name}</td>
	<td><input name="name" type="text"></td>
</tr><tr>
	<td>{$LNG.ad_ally_tag}</td>
	<td><input name="tag" type="text" size="5"></td>
</tr><tr>
	<td>{$LNG.ad_ally_delete_u}&nbsp;{$LNG.ad_ally_user_id}</td>
	<td><input name="delete_u" type="text"></td>
</tr><tr>
	<td>{$LNG.ad_ally_delete}</td>
	<td><input name="delete" type="checkbox"></td>
</tr><tr>
	<td>{$LNG.ad_ally_text1}</td>
	<td><textarea name="externo" type="text" rows="10" cols="80"></textarea></td>
</tr><tr>
	<td>{$LNG.ad_ally_text2}</td>
	<td><textarea name="interno" type="text" rows="10" cols="80"></textarea></td>
</tr><tr>
	<td>{$LNG.ad_ally_text3}</td>
	<td><textarea name="solicitud" type="text" rows="10" cols="80"></textarea></td>
</tr></table>
	{include file="EditorActions.tpl"}
</form>
{include file="overall_footer.tpl"}
