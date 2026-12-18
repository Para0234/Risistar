{block name="title" prepend}{$LNG.lm_messages}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="messages-page">
	<table class="rs-panel rs-panel-wide messages-cats">
		<tr>
			<td class="messages-cats-cell">
				<span id="loading" class="messages-loading" style="display:none;">{$LNG.loading}</span>
				<div class="messages-cats-grid">
					{foreach $CategoryList as $CategoryID => $CategoryRow}
					<a class="messages-cat{if $CategoryRow.unread > 0} has-unread{/if}" id="messcat_{$CategoryID}" href="#" onclick="Message.getMessages({$CategoryID});return false;" style="--cat-color:{$CategoryRow.color};">
						<span class="messages-cat-name">{$LNG.mg_type.{$CategoryID}}</span>
						<span class="messages-cat-counts"><span class="messages-cat-unread" id="unread_{$CategoryID}">{$CategoryRow.unread}</span>/<span id="total_{$CategoryID}">{$CategoryRow.total}</span></span>
					</a>
					{/foreach}
				</div>
			</td>
		</tr>
	</table>
	<table class="rs-panel rs-panel-wide messages-ops">
		<tr>
			<th>{$LNG.mg_game_operators}</th>
		</tr>
		{foreach $OperatorList as $OperatorName => $Operator}
		<tr>
			<td><span class="messages-op"><span class="messages-op-name">{$OperatorName|escape:'html'}</span> <span class="messages-op-role">({$Operator.role|escape:'html'})</span><a class="messages-icon-btn" href="#" onclick="return Dialog.PM({$Operator.id});" title="{$LNG.write_message|escape:'html'} : {$OperatorName|escape:'html'}" aria-label="{$LNG.write_message|escape:'html'}"><span class="rs-icon rs-icon-message" aria-hidden="true"></span></a></span></td>
		</tr>
		{/foreach}
	</table>
</div>
{/block}
{block name="script" append}
{if !empty($category)}
<script>$(function() {
	Message.getMessages({$category}, {$side}, {$kind});
})</script>
{/if}
{/block}
