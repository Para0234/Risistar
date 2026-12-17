{block name="content"}
{if empty($searchList)}
<p class="rs-buddy-search-empty">{$LNG.bu_search_none}</p>
{else}
<ul class="rs-buddy-search-list">
	{foreach $searchList as $searchRow}
	<li>
		<span class="rs-buddy-search-name">{$searchRow.username|escape:'html'}{if $searchRow.allyname} <span class="rs-buddy-search-ally">{$searchRow.allyname|escape:'html'}</span>{/if}</span>
		{if $searchRow.buddy == 'friend'}
		<span class="rs-buddy-search-state">{$LNG.bu_search_is_friend}</span>
		{elseif $searchRow.buddy == 'pending'}
		<span class="rs-buddy-search-state">{$LNG.bu_search_pending}</span>
		{else}
		<a href="#" class="rs-buddy-search-add" onclick="return Dialog.Buddy({$searchRow.userid});" title="{$LNG.sh_buddy_request}" aria-label="{$LNG.sh_buddy_request} : {$searchRow.username|escape:'html'}"><span class="rs-icon rs-icon-buddy" aria-hidden="true"></span><span>{$LNG.sh_buddy_request}</span></a>
		{/if}
	</li>
	{/foreach}
</ul>
{/if}
{/block}
