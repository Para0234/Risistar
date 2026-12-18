{include file="ins_header.tpl" stage=4}
	<h1>{$LNG.step4_head}</h1>
	<form action="index.php?mode=install&amp;step=8" method="post">
		<label class="half">{$LNG.step4_admin_name}<input type="text" name="username" value="{$name|default:''|escape}" minlength="3" maxlength="20" autocomplete="username" required></label>
		<label class="half">{$LNG.step4_admin_mail}<input type="email" name="email" value="{$mail|default:''|escape}" autocomplete="email" required></label>
		<label class="full">{$LNG.step4_admin_pass}<input type="password" name="password" minlength="6" autocomplete="new-password" required></label>
		<button class="button">{$LNG.step4_create}</button>
	</form>
{include file="ins_footer.tpl"}
