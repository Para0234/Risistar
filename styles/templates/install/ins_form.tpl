{include file="ins_header.tpl" stage=2}
	<h1>{$LNG.step1_head}</h1>
	<p>{$LNG.step1_desc}</p>
	<form action="index.php?mode=install&amp;step=4" method="post">
		<label class="wide">{$LNG.step1_mysql_server}<input type="text" name="host" value="{$host|default:''|escape}" placeholder="localhost" required></label>
		<label>{$LNG.step1_mysql_port}<input type="number" name="port" value="{$port|default:3306|escape}" min="1" max="65535" required></label>
		<label class="wide">{$LNG.step1_mysql_dbname}<input type="text" name="dbname" value="{$dbname|default:''|escape}" required></label>
		<label>{$LNG.step1_mysql_prefix}<input type="text" name="prefix" value="{$prefix|default:'uni1_'|escape}" maxlength="36" pattern="[A-Za-z_][A-Za-z0-9_]*"></label>
		<label class="half">{$LNG.step1_mysql_dbuser}<input type="text" name="user" value="{$user|default:''|escape}" autocomplete="off" required></label>
		<label class="half">{$LNG.step1_mysql_dbpass}<input type="password" name="passwort" autocomplete="new-password"></label>
		<button class="button">{$LNG.step1_connect}</button>
	</form>
{include file="ins_footer.tpl"}
