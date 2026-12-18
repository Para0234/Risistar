{include file="overall_header.tpl"}
<div class="adm-cards">
{foreach $metrics as $label => $value}<div>{$label}<strong>{$value|escape}</strong></div>{/foreach}
</div>
<h2><a href="?page=cronjob">Tâches planifiées ›</a></h2>
<table class="adm-data">
<tr><th>Tâche</th><th>État</th><th>Prochaine exécution UTC</th></tr>
{foreach $jobs as $job}
<tr><td>{$job.name|escape}</td><td class="{if $job.late}adm-down{elseif $job.isActive}adm-up{/if}">{$job.status}</td><td>{$job.next}</td></tr>
{foreachelse}<tr><td colspan="3">Aucune tâche.</td></tr>{/foreach}
</table>
<div class="adm-cards">
{foreach $versions as $label => $value}<div>{$label}<strong>{$value|escape}</strong></div>{/foreach}
</div>
{include file="overall_footer.tpl"}
