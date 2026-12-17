{include file="overall_header.tpl"}
{if in_array($smarty.get.page|default:'', ['accounteditor','create','qeditor'])}
<link rel="stylesheet" href="./styles/resource/css/admin/editor.css?v={$REV}">
<div class="adm-notice ed-notice" role="status">{$mes}</div>
{else}
<div class="adm-notice" role="status">{$mes}</div>
{/if}
{include file="overall_footer.tpl"}
