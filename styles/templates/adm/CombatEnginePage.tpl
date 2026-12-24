{include file="overall_header.tpl"}
<style>{literal}
.ce {max-width:1100px;margin:auto;text-align:left;font-variant-numeric:tabular-nums}
.ce h2 {font-size:15px;margin:26px 0 10px}
.ce p {color:#b4c3d6;margin:6px 0 12px;max-width:820px}
.ce form {display:inline}
.ce .row {display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.ce .card {padding:14px;background:#171f2a;border:1px solid #293849;border-radius:6px;margin-bottom:8px}
.ce .card.is-active {border-color:#55b8d9}
.ce .card strong {color:#edf5ff}
.ce table {width:100%;white-space:nowrap}
.ce table :is(td,th) {text-align:right}
.ce table :is(td,th):first-child {text-align:left}
.ce .scroll {overflow-x:auto}
.ce .warn {color:#fda4af}
{/literal}</style>
<div class="ce">
	
	{if $message}<p class="adm-message">{$message|escape}</p>{/if}

	<h2>{$LNG.ce_level}</h2>
	{foreach $levels as $n}
	<div class="card{if $level == $n} is-active{/if}">
		<div class="row">
			<strong>{$LNG["ce_level_$n"]}</strong>
			{if $level == $n}<span>· {$LNG.ce_current}</span>{elseif $canChange}
			<form method="post" action="admin.php?page=combatEngine" onsubmit="return confirm(this.dataset.ask);" data-ask="{$LNG.ce_confirm|sprintf:$LNG["ce_level_$n"]|escape}"><input type="hidden" name="token" value="{$adm_token}"><input type="hidden" name="action" value="level"><input type="hidden" name="level" value="{$n}"><button type="submit">{$LNG.ce_choose}</button></form>{/if}
			{if $canChange}<form method="post" action="admin.php?page=combatEngine"><input type="hidden" name="token" value="{$adm_token}"><input type="hidden" name="action" value="bench"><input type="hidden" name="level" value="{$n}"><button type="submit">{$LNG.ce_bench_run}</button></form>{/if}
		</div>
	</div>
	{/foreach}

	{if $bench !== null}
	<h2>{$LNG.ce_bench} · {$LNG["ce_level_$benchLevel"]}</h2>
	{if $bench.stopped}<p class="warn">{$LNG.ce_bench_stopped|sprintf:$benchBudget}</p>{/if}
	<div class="scroll"><table>
		<tr><th>{$LNG.ce_battle}</th><th>{$LNG.ce_units}</th><th>{$LNG.ce_median}</th><th>{$LNG.ce_max}</th><th>{$LNG.ce_peak}</th><th>{$LNG.ce_engine}</th></tr>
		{foreach $bench.rows as $row}
		<tr><td>{$LNG["ce_bench_{$row.name}"]}</td>{if $row.failed}<td colspan="5" class="warn">{$LNG.ce_failed}</td>{else}<td>{$row.units|number}</td><td>{$row.ms|number_format:1:',':' '} ms</td><td>{$row.max|number_format:1:',':' '} ms</td><td>{$row.peak|number_format:1:',':' '} Mo</td><td>{$LNG["ce_engine_{$row.engine}"]}</td>{/if}</tr>
		{/foreach}
	</table></div>
	{/if}

	<h2>{$LNG.ce_failures}</h2>
	{foreach $failures as $f}
	<details class="card">
		<summary>{$f.date|escape} · {$LNG["ce_level_{$f.level}"]} · {if $f.source == 'simulator'}Simulateur{else}{$LNG["ce_source_{$f.source}"]}{/if} · {$LNG.ce_attempt} {$f.attempt} · {$LNG.ce_seed} {if $f.seed === null}—{else}{$f.seed}{/if}</summary>
		<p class="warn">{$f.error|escape}</p>
		<label>{$LNG.ce_composition}<textarea readonly rows="6" style="width:100%" onclick="this.select()">{$f.composition|escape}</textarea></label>
	</details>
	{foreachelse}<p>{$LNG.ce_no_failures}</p>{/foreach}
	{if $older}<a href="admin.php?page=combatEngine&amp;before={$older}">{$LNG.ce_older}</a>{/if}

	<h2>{$LNG.ce_timing}</h2>
	<div class="row">
		{if $timingOn}<strong>{$LNG.ce_timing_on|sprintf:$timingUntil}</strong>
		{if $canChange}<form method="post" action="admin.php?page=combatEngine"><input type="hidden" name="token" value="{$adm_token}"><input type="hidden" name="action" value="timing_off"><button type="submit">{$LNG.ce_timing_stop}</button></form>{/if}
		{else}<strong>{$LNG.ce_timing_off}</strong>
		{if $canChange}<form method="post" action="admin.php?page=combatEngine"><input type="hidden" name="token" value="{$adm_token}"><input type="hidden" name="action" value="timing_on"><button type="submit">{$LNG.ce_timing_start|sprintf:$timingHours}</button></form>{/if}{/if}
		{if $summary && $canChange}<form method="post" action="admin.php?page=combatEngine"><input type="hidden" name="token" value="{$adm_token}"><input type="hidden" name="action" value="clear"><button type="submit">{$LNG.ce_clear}</button></form>{/if}
	</div>
	{if $summary}
	<div class="scroll"><table>
		<tr><th>{$LNG.ce_source}</th><th>{$LNG.ce_level}</th><th>{$LNG.ce_size}</th><th>{$LNG.ce_battles}</th><th>{$LNG.ce_median}</th><th>{$LNG.ce_p90}</th><th>{$LNG.ce_max}</th><th>{$LNG.ce_peak}</th></tr>
		{foreach $summary as $row}
		<tr><td>{if $row.source == 'simulator'}Simulateur{else}{$LNG["ce_source_{$row.source}"]}{/if}</td><td>{$LNG["ce_level_{$row.level}"]}</td><td>{$LNG["ce_size_{$row.size}"]}</td><td>{$row.battles|number}</td><td>{$row.median|number_format:1:',':' '} ms</td><td>{$row.p90|number_format:1:',':' '} ms</td><td>{$row.max|number_format:1:',':' '} ms</td><td>{$row.peak|number_format:1:',':' '} Mo</td></tr>
		{/foreach}
	</table></div>
	{else}<p>{$LNG.ce_no_rows}</p>{/if}
</div>
{include file="overall_footer.tpl"}
