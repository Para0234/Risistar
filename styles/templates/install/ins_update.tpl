{include file="ins_header.tpl"}
	{if !empty($updates)}
	<h1>{$LNG.upgrade_intro_welcome}</h1>
	<p>{sprintf($LNG.upgrade_available,$sql_revision,$file_revision)}</p>
	{foreach $updates as $file => $content}
	<details><summary>{$file}</summary><pre>{$content|escape}</pre></details>
	{/foreach}
	<form action="index.php?mode=doupgrade" method="post" onsubmit="this.querySelector('button').disabled = true">
		<button class="button">{$LNG.upgrade_start}</button>
	</form>
	{else}
	<h1>{$LNG.upgrade_uptodate}</h1>
	<p>{sprintf($LNG.upgrade_notavailable,$sql_revision)}</p>
	<a class="button" href="../index.php">{$LNG.upgrade_back}</a>
	{/if}
{include file="ins_footer.tpl"}
