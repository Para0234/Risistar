{include file="ins_header.tpl" stage=3}
	<div class="notice good"><p>{$LNG.step2_db_done}</p></div>
	<h1>{$LNG.step3_head}</h1>
	<p>{$LNG.step3_desc}</p>
	<form action="index.php?mode=install&amp;step=6" method="post" onsubmit="this.querySelector('button').disabled = true">
		<button class="button">{$LNG.step3_create}</button>
	</form>
{include file="ins_footer.tpl"}
