{include file="overall_header.tpl"}
{if $SearchFile != 'online' && $SearchFile != 'users'}
<div class="adm-quick-tabs">
	<a href="admin.php?page=search&amp;search=planet&amp;minimize=on" class="adm-quick-tab{if $SearchFile == 'planet'} is-active{/if}">{$LNG.mu_planet_list}</a>
	<a href="admin.php?page=search&amp;search=p_connect&amp;minimize=on" class="adm-quick-tab{if $SearchFile == 'p_connect'} is-active{/if}">{$LNG.mu_active_planets}</a>
	<a href="admin.php?page=search&amp;search=moon&amp;minimize=on" class="adm-quick-tab{if $SearchFile == 'moon'} is-active{/if}">{$LNG.mu_moon_list}</a>
</div>
{/if}
<form action="" method="POST">
<details id="seeker"{if !$minimize || !empty($error)} open{/if}>
<summary>Filtres de recherche</summary>
<div class="adm-seeker">
    <div class="adm-seeker-fields">
		<label class="adm-seeker-field adm-seeker-key"><span>{$se_intro}</span><input type="text" name="key_user" value="{$search}"></label>
		<label class="adm-seeker-field"><span>Catégorie</span>{html_options name=search options=$Selector.list selected=$SearchFile}</label>
		<label class="adm-seeker-field"><span>Champ</span>{html_options name=search_in options=$Selector.search selected=$SearchFor}</label>
		<label class="adm-seeker-field"><span>{$se_filter_title}</span>{html_options name=fuki options=$Selector.filter selected=$Searchmethod}</label>
		<label class="adm-seeker-field"><span>{$se_limit}</span>{html_options name=limit options=$Selector.limit selected=$limit}</label>
		<label class="adm-seeker-field"><span>Ordre</span>{html_options name=key_acc options=$Selector.order selected=$OrderBY}</label>
		{if $OrderBYParse}
		<label class="adm-seeker-field"><span>{$se_search_order}</span>{html_options name=key_order options=$OrderBYParse selected=$Order}</label>
		{/if}
		<div class="adm-seeker-field adm-seeker-submit"><input type="submit" value="{$se_search}"></div>
	</div>
	{if !empty($error)}
	<div class="adm-seeker-error">{$error}</div>
	{/if}
</div>
</details>

<table width="90%" border="0px">
{$PAGES}
</table>
{$LIST}
<br>
<table width="90%" border="0px">
{$PAGES}
</table>
</form>
{include file="overall_footer.tpl"}
