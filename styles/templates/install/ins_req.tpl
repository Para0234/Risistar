{include file="ins_header.tpl" stage=1}
	<h1>{$LNG.req_head}</h1>
	<ul class="checks">
		{foreach $checks as $check}
		<li class="{if $check.ok}good{elseif $check.required}bad{else}warn{/if}"><span class="fa fa-{if $check.ok}check{elseif $check.required}times{else}exclamation{/if}"></span><b>{$check.label}</b><em>{$check.state}</em></li>
		{/foreach}
	</ul>
	{if $ready}
	<a class="button" href="index.php?mode=install&amp;step=3">{$LNG.continue}</a>
	{else}
	<div class="notice bad" role="alert"><p>{$LNG.req_failed}</p></div>
	<a class="button" href="index.php?mode=install&amp;step=2">{$LNG.req_retry}</a>
	{/if}
{include file="ins_footer.tpl"}
