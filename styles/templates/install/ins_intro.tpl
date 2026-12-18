{include file="ins_header.tpl" stage=0}
	{if $stage === 'installed'}
	<h1>{$LNG.intro_upgrade_head}</h1>
	<p>{$LNG.intro_upgrade_text}</p>
	<a class="button" href="index.php?mode=upgrade">{$LNG.continueUpgrade}</a>
	<p class="hint">{$LNG.intro_reinstall}</p>
	{elseif $stage === 'broken'}
	<h1>{$LNG.intro_broken_head}</h1>
	<p>{$LNG.intro_broken_text}</p>
	{elseif $stage === 'empty'}
	<h1>{$LNG.intro_welcome}</h1>
	<p>{$LNG.intro_text}</p>
	<a class="button" href="index.php?mode=install&amp;step=2">{$LNG.intro_install}</a>
	{else}
	<h1>{$LNG.intro_resume_head}</h1>
	<a class="button" href="index.php?mode=install&amp;step={if $stage === 'tables'}7{else}5{/if}">{$LNG.continue}</a>
	{/if}
{include file="ins_footer.tpl"}
