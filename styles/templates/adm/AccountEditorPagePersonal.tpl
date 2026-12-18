{include file="overall_header.tpl"}
{include file="EditorAssets.tpl"}
<form class="ed" action="" method="post">
<input type="hidden" name="token" value="{$adm_token}">
	<a href="?page=accounteditor">‹ {$LNG.ad_back_to_menu}</a>
	<h2>{$LNG.ad_personal_title}</h2>
	{include file="EditorTarget.tpl" slot="id" caption=$LNG.input_id_user}
	<table data-for="id"><tr>
	<td>{$LNG.ad_personal_name}</td>
	<td><input name="username" type="text"></td>
</tr><tr>
	<td>{$LNG.ad_personal_pass}</td>
	<td><input name="password" type="password"></td>
</tr><tr>
	<td>{$LNG.ad_personal_email}</td>
	<td><input name="email" type="text"></td>
</tr><tr>
	<td>{$LNG.ad_personal_email2}</td>
	<td><input name="email_2" type="text"></td>
</tr><tr>
	<td>{$LNG.ad_personal_npc}</td>
	<td>{html_options name=npc options=$Selector}</td>
</tr><tr>
	<td>{$LNG.ad_personal_vacat}</td>
	<td>{html_options name=vacation options=$Selector}</td>
</tr><tr>
	<td>{$LNG.time_days}</td><td><input name="d" type="text" size="5" maxlength="5"></td>
</tr><tr>
	<td>{$LNG.time_hours}</td><td><input name="h" type="text" size="5" maxlength="10"></td>
</tr><tr>
	<td>{$LNG.time_minutes}</td><td><input name="m" type="text" size="5" maxlength="10"></td>
</tr><tr>
	<td>{$LNG.time_seconds}</td><td><input name="s" type="text" size="5" maxlength="10"></td>
</tr></table>
	{include file="EditorActions.tpl"}
</form>
{include file="overall_footer.tpl"}
