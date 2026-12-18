{include file="overall_header.tpl"}
{foreach $Messages as $message}<div class="adm-notice adm-down" role="alert">{$message}</div>{/foreach}
<nav class="adm-cards">
{if allowedTo('ShowInformationPage')}
<a href="?page=activity">Univers<strong>Activité et production</strong></a>
<a href="?page=infos">Maintenance<strong>Santé du serveur</strong></a>
{/if}
{if allowedTo('ShowSupportPage')}<a href="?page=support">Support<strong>Tickets ouverts · {$adm_support_ticks}</strong></a>{/if}
{if allowedTo('ShowSearchPage')}
<a href="?page=search&amp;search=online&amp;minimize=on">Présence<strong>En ligne</strong></a>
<a href="?page=search">Joueurs<strong>Recherche</strong></a>
{/if}
{if allowedTo('ShowTelemetryPage')}<a href="?page=telemetry">Télémétrie<strong>Signalements</strong></a>{/if}
{if allowedTo('ShowFlyingFleetPage')}<a href="?page=fleets">Flottes<strong>Vols en cours</strong></a>{/if}
{if allowedTo('ShowLogPage')}<a href="?page=log">Administration<strong>Journaux</strong></a>{/if}
</nav>
{include file="overall_footer.tpl"}
