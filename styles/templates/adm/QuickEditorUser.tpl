{include file="overall_header.tpl"}
{include file="EditorAssets.tpl"}
<form class="ed" method="post" id="userform" action="" data-send="?page=qeditor&amp;edit=player&amp;id={$id}&amp;action=send">
<input type="hidden" name="token" value="{$adm_token}">
<div class="ed-identity">
	{if $image}<img alt="" src="./styles/theme/gow/planeten/{$image|escape}.jpg">{/if}
	<div><strong>{$name|escape} · #{$id}</strong>
	<small>{$planetname|escape} · #{$planetid} · [{$galaxy}:{$system}:{$planet}] · {$field_min} / {$field_max} cases</small></div>
</div>
<table>
<tr><td width="50%">{$LNG.qe_username}:</td><td width="50%"><input name="name" type="text" size="15" value="{$name|escape}" autocomplete="off"></td></tr>

{if $authlevel != $smarty.const.AUTH_USR}
<tr style="height:26px;"><td width="50%">{$LNG.qe_authattack}:</td><td width="50%"><input type="checkbox" name="authattack"{if $authattack != 0} checked{/if}></td></tr>
{/if}
{if $ChangePW}
<tr style="height:26px;"><td width="50%">{$LNG.qe_password}:</td><td width="50%"><a href="#" onclick="$('#password').css('display', '');$(this).css('display', 'none');return false">{$LNG.qe_change}</a><input style="display:none;" id="password" name="password" type="password" size="15" value="" autocomplete="off"></td></tr>
{/if}
{if $ChangePW}
<tr style="height:26px;"><td width="50%">{$LNG.qe_allowmulti}:</td><td width="50%">{html_options name="multi" options=$yesorno selected=$multi}</td></tr>
{/if}
</table>
<h2>{$LNG.qe_resources}</h2>
<section class="ed-grid">
	{include file="EditorItem.tpl" number=921 field="darkmatter" amount=$darkmatter current=$darkmatter_c}
</section>
<h2>{$LNG.qe_tech}</h2>
<section class="ed-grid">
	{foreach $tech as $number => $element}
		{include file="EditorItem.tpl" number=$number field=$element.type amount=$element.input current=$element.count}
	{/foreach}
</section>
<h2>{$LNG.qe_officier}</h2>
<section class="ed-grid">
	{foreach $officier as $number => $element}
		{include file="EditorItem.tpl" number=$number field=$element.type amount=$element.input current=$element.count}
	{/foreach}
</section>
{include file="EditorActions.tpl"}
</form>
{include file="overall_footer.tpl"}
