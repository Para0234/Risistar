{block name="title" prepend}{$LNG.lm_search}{/block}
{block name="content"}
<link rel="stylesheet" type="text/css" href="./styles/resource/css/ingame/responsive-panel.css?v={$REV}">
<table class="rs-panel rs-panel-wide" style="width:100%;max-width:760px">
	<tr>
		<th>{$LNG.sh_search_in_the_universe} <span id="loading" style="display:none;">{$LNG.sh_loading}</span></th>
	</tr>
	<tr>
		<td>
			<form id="search-form">
				{html_options options=$modeSelector name="type" id="type"}
				<input type="text" name="searchtext" id="searchtext">
				<input type="submit" value="{$LNG.sh_search}">
			</form>
		</td>
	</tr>
</table>
<div id="search-results" class="table-scroll"></div>
{/block}