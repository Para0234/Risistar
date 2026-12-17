{include file="overall_header.tpl"}
<h2>Production nette estimée sur 24 h</h2>
<div class="adm-cards">
{foreach $rates as $label => $rate}<div>{$label}<strong>{$rate}</strong></div>{/foreach}
</div>
<div class="adm-split">
<section>
<h2>Actifs par jour UTC</h2>
{foreach $days as $row}
<div class="adm-bar"><time>{$row.day|escape}</time><meter min="0" max="{$peak}" value="{$row.active}"></meter><b>{$row.active}</b></div>
{foreachelse}<p class="adm-notice">Aucune activité enregistrée sur 14 jours.</p>{/foreach}
</section>
<section>
<h2>Progression sur {$spans[$span]}</h2>
<nav class="adm-sort">{foreach $spans as $key => $label}<a href="?page=activity&amp;span={$key}&amp;gains={$gainSort}{if $losses}&amp;sort=losses{/if}" {if $span == $key}aria-current="page"{/if}>{$label}</a>{/foreach}</nav>
<nav class="adm-sort"><a href="?page=activity&amp;span={$span}&amp;gains={$gainSort}" {if !$losses}aria-current="page"{/if}>Plus fortes hausses</a><a href="?page=activity&amp;span={$span}&amp;sort=losses&amp;gains={$gainSort}" {if $losses}aria-current="page"{/if}>Plus fortes baisses</a></nav>
{if $players}
<table class="adm-data">
<tr><th>Joueur</th><th>Rang</th><th>Places</th><th>Points</th><th>Écart</th></tr>
{foreach $players as $p}
<tr><td><a href="?page=accountdata&amp;id_u={$p.id}">{$p.username|escape}</a></td><td>{$p.total_rank}</td>
<td>{if $p.places > 0}+{/if}{$p.places}</td><td>{$p.total_points|number}</td>
<td class="{if $p.delta < 0}adm-down{elseif $p.delta > 0}adm-up{/if}">{if $p.delta > 0}+{/if}{$p.delta|number}</td></tr>
{/foreach}
</table>
{else}<p class="adm-notice">Comparaison indisponible.</p>{/if}
</section>
</div>
<div class="adm-split adm-full">
<section>
<h2 title="Solde actuel, en vol compris, et matière noire, puis gains et pertes des dernières 24 h. Équivalent métal : 1 cristal = 2 métal, 1 deutérium = 4 métal">Ressources par joueur</h2>
{if $gains}
<div class="adm-scroll">
<table class="adm-data adm-gains">
<tr><th>Joueur</th>{foreach $gainColumns as $key => $label}<th><a href="?page=activity&amp;gains={$key}&amp;span={$span}{if $losses}&amp;sort=losses{/if}" {if $gainSort == $key}aria-current="page"{/if}>{$label}</a></th>{/foreach}</tr>
{foreach $gains as $g}
<tr><td><a href="?page=accountdata&amp;id_u={$g.id}">{$g.username|escape}</a></td>
{foreach $gainColumns as $key => $label}<td{if $g.tips[$key]} title="{$g.tips[$key]}"{/if}{if $g[$key] < 0} class="adm-down"{/if}>{$g[$key]|number}</td>{/foreach}</tr>
{/foreach}
</table>
</div>
{else}<p class="adm-notice">Aucun gain sur 24 h.</p>{/if}
</section>
</div>
{include file="overall_footer.tpl"}
