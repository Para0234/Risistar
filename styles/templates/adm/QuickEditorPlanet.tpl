{include file="overall_header.tpl"}
{include file="EditorAssets.tpl"}
<form class="ed" method="post" id="userform" action="" data-send="?page=qeditor&amp;edit=planet&amp;id={$id}&amp;action=send">
<input type="hidden" name="token" value="{$adm_token}">
<div class="ed-identity">
	{if $image}<img alt="" src="./styles/theme/gow/planeten/{$image|escape}.jpg">{/if}
	<div><strong>{$name|escape} · #{$id}</strong>
	<small>{$ownername|escape} · #{$ownerid} · [{$galaxy}:{$system}:{$planet}] · {$field_min} / {$field_max} cases</small></div>
</div>
<table>
<tr><td width="50%">{$LNG.qe_planetname}:</td><td width="50%"><input name="name" type="text" size="15" value="{$name|escape}"></td></tr>


<tr><td width="50%">{$LNG.qe_fields}:</td><td width="50%">{$field_min} / <input name="field_max" type="text" size="3" value="{$field_max}"></td></tr>
<tr style="height:26px;"><td width="50%">{$LNG.qe_temp}:</td><td width="50%">{$temp_min} / {$temp_max}</td></tr>
</table>
<h2>{$LNG.qe_resources}</h2>
<section class="ed-grid">
	{include file="EditorItem.tpl" number=901 field="metal" amount=$metal current=$metal_c}
	{include file="EditorItem.tpl" number=902 field="crystal" amount=$crystal current=$crystal_c}
	{include file="EditorItem.tpl" number=903 field="deuterium" amount=$deuterium current=$deuterium_c}
</section>
<h2>{$LNG.qe_build}</h2>
<section class="ed-grid">
	{foreach $build as $number => $element}
		{include file="EditorItem.tpl" number=$number field=$element.type amount=$element.input current=$element.count}
	{/foreach}
</section>
<h2>{$LNG.qe_fleet}</h2>
<section class="ed-grid">
	{foreach $fleet as $number => $element}
		{include file="EditorItem.tpl" number=$number field=$element.type amount=$element.input current=$element.count}
	{/foreach}
</section>
<h2>{$LNG.qe_defensive}</h2>
<section class="ed-grid">
	{foreach $defense as $number => $element}
		{include file="EditorItem.tpl" number=$number field=$element.type amount=$element.input current=$element.count}
	{/foreach}
</section>
{include file="EditorActions.tpl"}
</form>
{include file="overall_footer.tpl"}
