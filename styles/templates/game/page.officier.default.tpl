{block name="title" prepend}{if $officierView|default:'' == 'classes'}{$LNG.lm_classes|default:'Classes'}{elseif !empty($officerPages.officers)}{$LNG.lm_officiers}{else}{$LNG.of_dm_extras|default:'Bonus temporaires'}{/if}{/block}
{block name="content"}
{* Two pages: Classes (mode=classes) and Officiers (default). Without a view both are shown. *}
{assign var=officierView value=$officierView|default:''}
<div class="officier-page{if $officierView} officier-view-{$officierView}{/if}">
{if $officierView != 'officers'}{include file="shared.officier.classes.tpl"}{/if}
{if $officierView != 'classes'}{include file="shared.officier.officers.tpl"}{/if}
</div>
{/block}
{block name="script"}
<script src="scripts/game/officier.js?v={$REV}"></script>
{/block}
