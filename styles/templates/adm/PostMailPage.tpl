{include file="overall_header.tpl"}

<div class="lair-cfg">
	{if $saved}<div class="notice">{$LNG.pm_saved}</div>{/if}

	<div class="card">
		<form method="post" action="?page=postmail">
		<input type="hidden" name="token" value="{$adm_token}">
		<table>
		<tr>
			<td class="label"><label for="pm-mode">{$LNG.pm_mode}</label></td>
			<td>{html_options name="post_mail_mode" id="pm-mode" class="wide" options=$modeOptions selected=$mode}</td>
		</tr>
		<tr>
			<td class="label"><label for="pm-carry">{$LNG.pm_carry}</label></td>
			<td>{html_options name="post_mail_carry" id="pm-carry" class="wide" options=$carryOptions selected=$carry}
				<input type="submit" value="{$LNG.pm_save}"></td>
		</tr>
		</table>
		</form>
	</div>
</div>

{include file="overall_footer.tpl"}
