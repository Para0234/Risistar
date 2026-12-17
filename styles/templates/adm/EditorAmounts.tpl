{include file="overall_header.tpl"}
{include file="EditorAssets.tpl"}
<form class="ed" method="post" action="">
<input type="hidden" name="token" value="{$adm_token}">
	<a href="?page=accounteditor">‹ {$LNG.ad_back_to_menu}</a>
	<h2>{$heading}</h2>
	{include file="EditorTarget.tpl" slot="id" caption=$caption}
	<section class="ed-grid" data-for="id">
	{foreach $inputlist as $id => $input}
		{include file="EditorItem.tpl" number=$id field=$input.type amount=0}
	{/foreach}
	</section>
	{include file="EditorActions.tpl" delta=true}
</form>
{include file="overall_footer.tpl"}
