{include file="overall_header.tpl"}
{include file="EditorAssets.tpl"}
<form class="ed" method="post" action="">
<input type="hidden" name="token" value="{$adm_token}">
	<a href="?page=accounteditor">‹ {$LNG.ad_back_to_menu}</a>
	<h2>{$LNG.resources_title}</h2>
	{include file="EditorTarget.tpl" slot="id" caption=$LNG.input_id_p_m}
	<section class="ed-grid" data-for="id">
		{include file="EditorItem.tpl" number=901 field="metal" amount=0}
		{include file="EditorItem.tpl" number=902 field="cristal" amount=0}
		{include file="EditorItem.tpl" number=903 field="deut" amount=0}
	</section>
	<h2>{$LNG.tech.921}</h2>
	{include file="EditorTarget.tpl" slot="id_dark" caption=$LNG.input_id_user}
	<section class="ed-grid" data-for="id_dark">
		{include file="EditorItem.tpl" number=921 field="dark" amount=0}
	</section>
	{include file="EditorActions.tpl" delta=true}
</form>
{include file="overall_footer.tpl"}
