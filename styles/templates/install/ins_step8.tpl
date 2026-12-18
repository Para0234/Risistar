{include file="ins_header.tpl" stage=5}
	<h1>{$LNG.step6_head}</h1>
	<p>{$LNG.step6_desc}</p>
	{if $unlocked}<div class="notice bad" role="alert"><p>{$LNG.step6_unlocked}</p></div>{/if}
	<a class="button" href="../admin.php">{$LNG.login}</a>
{include file="ins_footer.tpl"}
