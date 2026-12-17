{block name="title" prepend}{$LNG.lm_options}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-settings.css?v={$REV}">
<form action="game.php?page=settings&amp;mode=send" method="post">
	<table class="table519 rs-panel">
		<tr>
			<th colspan="2">{$LNG.op_vacation_mode_active_message} {$vacationUntil}</th>
		</tr>
		<tr>
			<td>{$LNG.op_end_vacation_mode}</td>
			<td><input name="vacation" type="checkbox" value="1" {if !$canVacationDisbaled}disabled{/if}></td>
		</tr><tr>
			<td>{$LNG.op_dlte_account} <span role="button" tabindex="0" class="rs-help" aria-expanded="false" aria-label="{$LNG.op_help}" data-help="{$deleteHelp|escape:'html'}">?</span></td>
			<td><input name="delete" type="checkbox" value="1" {if $delete > 0}checked="checked"{/if}></td>
		</tr>
		<tr>
			<td>{$LNG.op_old_pass}</td>
			<td><input name="password" size="20" type="password" class="autocomplete"></td>
		</tr>
		<tr>
			<td colspan="2"><div class="settings-save"><input type="submit" value="{$LNG.op_save_changes}"></div></td>
		</tr>
	</table>
</form>
{/block}