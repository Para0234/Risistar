{include file="overall_header.tpl"}
<form class="adm-login" method="post">
<input type="hidden" name="token" value="{$adm_token}">
<h1>{$LNG.adm_login}</h1>
{if !empty($error)}<div class="adm-login-error" role="alert">{$error|escape}</div>{/if}
<label>{$LNG.adm_username}<input type="text" autocomplete="username" readonly value="{$username|escape}"></label>
<label>{$LNG.adm_password}<input type="password" name="admin_pw" autocomplete="current-password" required autofocus></label>
<input type="submit" value="{$LNG.adm_absenden|escape}">
</form>
{include file="overall_footer.tpl"}
