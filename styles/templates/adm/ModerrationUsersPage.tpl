{include file="overall_header.tpl"}
<div class="lair-cfg">
	<div class="card">
		<h2>{$LNG.roles_change}</h2>
		<form action="admin.php?page=rights&amp;mode=users" method="post">
		<input type="hidden" name="token" value="{$adm_token}">
		<div class="roles-pick">
			<div class="roles-filters">{foreach $filters as $key => $label}<a href="?page=rights&amp;mode=users{if $key}&amp;get={$key}{/if}"{if $key == $filter} class="on"{/if}>{$label}</a>{/foreach}</div>
			<input type="text" class="wide" placeholder="{$LNG.roles_search}" onkeyup="UserList.set(this.value)" autocomplete="off">
			<select name="id_1" size="12" required>{$UserList}</select>
		</div>
		<table>
		<tr>
			<td class="label">{$LNG.ad_authlevel_auth}</td>
			<td>{html_options name=authlevel options=$Selector} <input type="submit" value="{$LNG.button_submit}"></td>
		</tr>
		</table>
		</form>
	</div>

	<div class="card">
		<h2>{$LNG.roles_team}</h2>
		<table>
		{foreach $team as $member}
		<tr><td class="label">{$member.name|escape}</td><td>{$member.role}</td></tr>
		{/foreach}
		</table>
	</div>

	<div class="card">
		<h2>{$LNG.roles_rights}</h2>
		<table class="roles-grid">
		<tr><th></th><th class="num">{$LNG.rank_1}</th><th class="num">{$LNG.rank_3}</th></tr>
		{foreach $grid as $group}
		<tr class="today"><td colspan="3">{$group.heading}</td></tr>
		{foreach $group.rows as $row}
		<tr>
			<td>{$row.label}</td>
			<td class="num">{if !$row.staff}<span class="off">—</span>{elseif $row.staffLimit}<span class="warn">{$row.staffLimit}</span>{else}<span class="on">✓</span>{/if}</td>
			<td class="num">{if !$row.admin}<span class="off">—</span>{elseif $row.adminLimit}<span class="warn">{$row.adminLimit}</span>{else}<span class="on">✓</span>{/if}</td>
		</tr>
		{/foreach}
		{/foreach}
		</table>
	</div>
</div>
<script>var UserList = new filterlist(document.getElementsByName('id_1')[0]);</script>
{include file="overall_footer.tpl"}
