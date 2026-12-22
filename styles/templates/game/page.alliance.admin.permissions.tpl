{block name="title" prepend}{$LNG.lm_alliance}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<div class="ally-page ally-page--wide">
	{include file="shared.alliance.adminNav.tpl" allyNav="permissions"}
	<form action="game.php?page=alliance&amp;mode=admin&amp;action=permissionsSend" method="post" class="rs-panel rs-panel-wide ally-panel">
		<input type="hidden" value="1" name="send">
		<header class="rs-panel-head"><h2 class="rs-panel-title">{$LNG.al_configura_ranks}</h2></header>
		<div class="ally-table-wrap ally-rights-scroll" tabindex="0">
			<table class="ally-table ally-rights-table">
				<thead>
					<tr>
						<th scope="col" class="is-center">{$LNG.al_dlte}</th>
						<th scope="col">{$LNG.al_rank_name}</th>
						{foreach $availableRanks as $rankName}
						<th scope="col" class="is-center ally-right-heading">
							<button type="button" class="ally-right-help" aria-label="{$LNG.al_rank_desc[$rankName]|escape:'html'}">
								<svg class="ally-right-icon" aria-hidden="true"><use href="styles/resource/images/alliance/rights.svg?v={$REV}#{$rankName}"></use></svg>
							</button>
						</th>
						{/foreach}
					</tr>
				</thead>
				<tbody>
				{foreach $rankList as $rowId => $rankRow}
					<tr>
						<td class="is-center"><a data-rs-post href="game.php?page=alliance&amp;mode=admin&amp;action=permissionsSend&amp;deleteRank={$rowId}" class="ally-icon-btn ally-icon-btn--danger" title="{$LNG.al_dlte|escape:'html'}" aria-label="{$LNG.al_dlte|escape:'html'}"><span class="rs-icon rs-icon-close" aria-hidden="true"></span></a></td>
						<td><input type="text" name="rank[{$rowId}][rankName]" class="ally-input ally-input--compact" value="{$rankRow.rankName}" aria-label="{$LNG.al_rank_name|escape:'html'}"></td>
						{foreach $availableRanks as $rankId => $rankName}
						<td class="is-center"><input type="checkbox" name="rank[{$rowId}][{$rankId}]" value="1" title="{$LNG.al_rank_desc[$rankName]|escape:'html'}" aria-label="{$LNG.al_rank_desc[$rankName]|escape:'html'}"{if $rankRow[$rankName]} checked{/if}{if !$ownRights[$rankName]} disabled{/if}></td>
						{/foreach}
					</tr>
				{foreachelse}
					<tr>
						<td colspan="{count($availableRanks) + 2}" class="ally-empty">{$LNG.al_no_ranks_defined}</td>
					</tr>
				{/foreach}
				</tbody>
			</table>
		</div>
		{if $rankList}
		<div class="ally-actions ally-actions--end"><button type="submit" class="ally-btn ally-btn--primary">{$LNG.al_save}</button></div>
		{/if}
	</form>

	<details class="rs-panel rs-panel-wide ally-panel ally-collapsible"{if !$rankList} open{/if}>
		<summary class="rs-panel-head"><h2 class="rs-panel-title">+ {$LNG.al_create_new_rank}</h2></summary>
		<form action="game.php?page=alliance&amp;mode=admin&amp;action=permissionsSend" method="post" class="ally-new-rank">
			<label class="ally-field"><span class="ally-field-label">{$LNG.al_rank_name}</span><input type="text" name="newrank[rankName]" class="ally-input" size="20" maxlength="32" id="rankName" required></label>
			<div class="ally-checks ally-checks--rights">
				{foreach $availableRanks as $rankId => $rankName}
				<label class="ally-check" for="rank_{$rankId}">
					<input type="checkbox" name="newrank[{$rankId}]" value="1" id="rank_{$rankId}">
					<svg class="ally-right-icon" aria-hidden="true"><use href="styles/resource/images/alliance/rights.svg?v={$REV}#{$rankName}"></use></svg>
					<span>{$LNG.al_rank_desc[$rankName]|escape:'html'}</span>
				</label>
				{/foreach}
			</div>
			<div class="ally-actions ally-actions--end"><button type="submit" class="ally-btn ally-btn--primary">{$LNG.al_create}</button></div>
		</form>
	</details>
</div>
{/block}
{block name="script" append}
<script>
{literal}
$(function () {
	const tip = $('#tooltip');
	const strip = $('.ally-rights-scroll');
	let scrollAtOpen;
	function showRight() {
		const box = this.getBoundingClientRect();
		scrollAtOpen = strip.scrollLeft();
		tip.text(this.getAttribute('aria-label'));
		placeTip(tip, window.scrollX + box.left, window.scrollY + box.bottom + 5, false);
	}
	function hideRight() {
		scrollAtOpen = undefined;
		tip.hide();
	}
	$('.ally-right-help').on('mouseenter focus click', showRight).on('mouseleave blur', hideRight)
		.on('keydown', function (event) {
			if (event.key === 'Escape') hideRight();
		});
	strip.on('scroll', function () {
		if (scrollAtOpen !== undefined && this.scrollLeft !== scrollAtOpen) hideRight();
	});
});
{/literal}
</script>
{/block}
