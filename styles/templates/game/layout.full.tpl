{include file="main.header.tpl" bodyclass="full"}
{if $hasAdminAccess}
<div class="container-fluid globalWarning">
{$LNG.admin_access_1} <a href="javascript:;" id="drop-admin">{$LNG.admin_access_link}</a>{$LNG.admin_access_2}
</div>
{/if}
{include file="main.navigation.tpl" nocache}
{include file="main.topnav.tpl"}
<div class="container-fluid" id="content" >{if !empty($staffPageModuleOff)}<div class="staff-module-off">{$LNG.staff_page_module_off}</div>{/if}{block name="content"}{/block}</div>
{foreach $cronjobs as $cronjob}<img src="cronjob.php?cronjobID={$cronjob}" alt="">{/foreach}
{include file="main.footer.tpl" nocache}