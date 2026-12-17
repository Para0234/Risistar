{block name="title" prepend}{$LNG.lm_expeditions}{/block}
{block name="content"}
{assign var=x value=$LNG.xp}
<div class="xp" data-token="{$readToken}" data-error="{$x.error|escape:'html'}" data-title="{$x.reports|escape:'html'}">
	<section>
		<header><strong>{$x.active}</strong><span>{$active|count} / {$slots} {$x.slots}</span></header>
		{if $active}
		<div class="xp-grid xp-flight xp-head">
			<span>{$x.fleet}</span><span>{$x.sector}</span><span>{$x.progress}</span><span>{$x.cargo}</span><span>{$x.last}</span><span>{$x.next}</span>
		</div>
		{foreach $active as $f}
		<article data-remaining="{$f.remaining}">
			<div class="xp-grid xp-flight">
				<div class="xp-ships">{foreach $f.ships as $s}<span><i class="spy-class-icon spy-ci-{$s.icon}"></i>{$s.name} ×{$s.count}</span>{/foreach}</div>
				<span class="xp-sector">{$f.sector}</span>
				<div><div class="xp-bar"><i style="width:{$f.percent}%"></i></div>{$f.status}</div>
				<div><div class="xp-bar xp-hold"><i style="width:{$f.fill}%"></i></div><span class="xp-mobile">{$x.cargo} · </span>{$f.cargo}</div>
				<div class="xp-last" title="{$f.last|escape:'html'}">{$f.last|escape:'html'}</div>
				<div><time></time>
					{if !$f.back}<button type="button" aria-controls="journal-{$f.id}" aria-expanded="false">{$x.journal}</button>
					{elseif $f.report}<button type="button" data-report="{$f.report}">{$x.read}</button>{/if}
				</div>
			</div>
			{if !$f.back}
			<ul id="journal-{$f.id}" hidden>
				{foreach $f.lines as $line}<li>{$line}</li>{/foreach}
				<li>{$x.point} <time data-remaining="{$f.point}"></time></li>
			</ul>
			{/if}
		</article>
		{/foreach}
		{else}
		<div class="xp-empty">{if $needsTech}{$needsTech}{else}{$x.empty} <a href="{$launchUrl|escape}">{$x.launch} ›</a>{/if}</div>
		{/if}
	</section>

	<section>
		<header><strong>{$x.summary}</strong><span>{$x.fuel}</span></header>
		<div class="xp-tools">
			<div>{foreach $periods as $length => $period}<button type="button" data-range="{$length}" aria-pressed="{if $length == 7}true{else}false{/if}">{$x["period`$length`"]}</button>{/foreach}</div>
			<div><button type="button" data-unit="metal" aria-pressed="true" class="tooltip" data-tooltip-content="{$metalRate|escape}">{$x.metal}</button><button type="button" data-unit="points" aria-pressed="false">{$x.points}</button></div>
		</div>
		{foreach $periods as $length => $period}
		{assign var=t value=$period.total}
		<div class="xp-summary" data-period="{$length}"{if $length != 7} hidden{/if}>
			<div class="xp-tiles">
				<div>{$x.trips}<strong>{$t.trips|number}</strong></div>
				<div>{$x.gain}{foreach $period.values as $unit => $v}<strong class="xp-{$unit}" data-sign="{$v.sign}">{$v.net}</strong>{/foreach}</div>
				<div>{$x.found}<strong class="xp-found">{foreach $period.found as $c}<span class="tooltip" data-tooltip-content="{$c.tip|escape}"><i class="spy-class-icon spy-ci-{$c.icon}"></i>{$c.count|number}</span>{foreachelse}0{/foreach}</strong></div>
				<div>{$x.loss}{foreach $period.values as $unit => $v}<strong class="xp-{$unit}"{if $v.lost != '0'} data-sign="-1"{/if}>{$v.lost}</strong>{/foreach}</div>
				<div>{$x.treasures}<strong class="xp-gold">{$t.treasures_kept|number} / {$t.treasures_spotted|number}</strong></div>
				<div>{$x.rate}{foreach $period.values as $unit => $v}<strong class="xp-{$unit}" data-sign="{$v.sign}">{$v.rate}</strong>{/foreach}</div>
			</div>
			<div class="xp-plot">
				{$x.daily} <output></output>
				{if !$t.trips}<div class="xp-empty">—</div>{else}
				{foreach $period.charts as $unit => $bars}
				<div class="xp-{$unit} xp-scroll">
					<div class="xp-chart{if $bars|count > 7} xp-dense{/if}">
					{foreach $bars as $bar}
						<button type="button" title="{$bar.date} · {$bar.label}" aria-label="{$bar.date} · {$bar.label}">
							<span><i style="height:{$bar.height}%"{if $bar.value < 0} class="xp-loss"{/if}><em>{$bar.label}</em></i></span>
							<small>{$bar.date}</small>
						</button>
					{/foreach}
					</div>
				</div>
				{/foreach}
				{/if}
			</div>
		</div>
		{/foreach}
	</section>

	<section id="xp-reports">
		<header class="xp-reports-head"><strong><span class="xp-long">{$x.reports}</span><span class="xp-short">{$x.reports_short}</span> (<span data-count>{$tripCount}</span>)</strong><span class="xp-actions"><button type="button" data-all{if !$expedition_unseen} hidden{/if}><span class="xp-long">{$x.mark}</span><span class="xp-short">{$x.mark_short}</span></button><button type="button" data-delete-read{if !$readCount} hidden{/if}><span class="xp-long">{$x.delete_read}</span><span class="xp-short">{$x.delete_read_short}</span></button></span></header>
		{if $reports}
		<div class="xp-grid xp-report xp-head">
			<span>{$x.date}</span><span>{$x.sector}</span><span>{$x.outcome}</span><span>{$x.ships}</span><span>{$x.summary}</span><span></span>
		</div>
		{foreach $reports as $r}
		{assign var=outcome value=$r.outcome}
		<div class="xp-grid xp-report{if $r.report_unread} xp-unread{/if}">
			<span>{$r.date}</span><span class="xp-sector">[{$r.galaxy}:{$r.solar_system}:{$sector}]</span>
			<div><span class="xp-tag xp-{$outcome}">{$x[$outcome]}</span> {$x["`$outcome`_text"]}</div>
			<span><span class="xp-mobile">{$x.ships} </span>{$r.ships}</span>
			<div>{foreach $r.values as $unit => $v}<span class="xp-{$unit}" data-sign="{$v.sign}">{$v.net} ({$v.rate})</span>{/foreach}</div>
			<div class="xp-row-actions"><button type="button" data-report="{$r.report_message}">{$x.read}</button><button type="button" class="xp-delete" data-delete="{$r.report_message}" title="{$x.delete|escape:'html'}" aria-label="{$x.delete|escape:'html'}">✕</button></div>
		</div>
		{/foreach}
		{if $pages > 1}
		<div class="xp-pages">
			{if $side > 1}<a href="?page=expeditions&amp;side={$side-1}#xp-reports">‹</a>{/if}
			{$side} / {$pages}
			{if $side < $pages}<a href="?page=expeditions&amp;side={$side+1}#xp-reports">›</a>{/if}
		</div>
		{/if}
		{else}<div class="xp-empty">{$x.none}</div>{/if}
	</section>
</div>
{/block}
