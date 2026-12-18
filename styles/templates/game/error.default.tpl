{block name="title" prepend}{$LNG.fcm_info}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<section class="rs-panel rs-notice">
	<header class="rs-panel-head">
		<h2 class="rs-panel-title">{$LNG.fcm_info}</h2>
	</header>
	<div class="rs-panel-body">
		<div class="rs-panel-text">{$message}</div>
		{if !empty($redirectButtons)}
		<div class="rs-panel-actions">
			{foreach $redirectButtons as $button}<a class="rs-panel-btn" href="{$button.url}">{$button.label}</a>{/foreach}
		</div>
		{/if}
	</div>
</section>
<script>
(function () {
	var title = document.getElementById("dialogChromeTitle");
	if (title && document.body.classList.contains("in-dialog") && !title.textContent) {
		title.textContent = {$LNG.fcm_info|json};
	}
})();
</script>
{/block}
