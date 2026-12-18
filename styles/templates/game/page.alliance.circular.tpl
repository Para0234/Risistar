{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<form name="message" id="message" class="rs-panel rs-panel-wide ally-panel ally-popup-form" onsubmit="return false;">
	<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_circular_send_ciruclar}</h2></header>
	<div class="ally-form-stack">
		<label class="ally-field"><span class="ally-field-label">{$LNG.al_receiver}</span>{html_options name=rankID options=$RangeList class="ally-input"}</label>
		<label class="ally-field"><span class="ally-field-label">{$LNG.mg_subject}</span><input type="text" name="subject" id="subject" class="ally-input" size="40" maxlength="40" value="{$LNG.mg_no_subject}"></label>
		<label class="ally-field"><span class="ally-field-label">{$LNG.al_message} <span class="ally-counter">(<span id="cntChars">0</span> / 5000 {$LNG.al_characters})</span></span><textarea name="text" class="ally-input" cols="60" rows="8" maxlength="5000" onkeyup="$('#cntChars').text($(this).val().length);"></textarea></label>
	</div>
	<div class="ally-actions ally-actions--end">
		<input type="reset" class="ally-btn" value="{$LNG.al_circular_reset}">
		<input type="button" class="ally-btn ally-btn--primary" onClick="return check();" name="button" value="{$LNG.al_circular_send_submit}">
	</div>
</form>
{/block}
{block name="script" append}
<script type="text/javascript">
function check(){
	if(document.message.text.value == '') {
		RisistarDialog.alert('{$LNG.mg_empty_text|escape:'javascript'}');
		return false;
	} else {
		$.post('game.php?page=alliance&mode=circular&action=send&ajax=1', $('#message').serialize(), function(data){
			data = $.parseJSON(data);
			RisistarDialog.alert(data.message).then(function() {
				if(!data.error) {
					parent.$.fancybox.close();
				}
			});
		});
		return true;
	}
}
</script>
{/block}
