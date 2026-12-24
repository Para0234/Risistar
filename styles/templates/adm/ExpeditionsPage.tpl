{include file="overall_header.tpl"}
<style>{literal}
.expe-cfg { width: min(100%, 900px); margin:0 auto; color:#e2e8f0; text-align:left; }
.expe-cfg h1 { font-size:16px; margin:12px 0 4px; color:#f8fafc; }
.expe-cfg .intro { color:#94a3b8; margin:0 0 12px; }
.expe-cfg .notice { padding:8px 10px; margin:0 0 10px; border-radius:4px; background:#14532d; border:1px solid #166534; color:#dcfce7; }
.expe-cfg .errors { padding:8px 10px; margin:0 0 10px; border-radius:4px; background:#450a0a; border:1px solid #7f1d1d; color:#fee2e2; }
.expe-cfg .errors ul { margin:4px 0 0 18px; padding:0; }
.expe-cfg .card { background:#1e293b; border:1px solid #334155; border-radius:6px; margin:0 0 12px; }
.expe-cfg .card h2 { font-size:13px; margin:0; padding:8px 12px; background:#0f172a; border-bottom:1px solid #334155; border-radius:6px 6px 0 0; color:#f1f5f9; }
.expe-cfg table { width:100%; border-collapse:collapse; }
.expe-cfg td { padding:6px 12px; border-top:1px solid #273449; vertical-align:middle; background:transparent; }
.expe-cfg tr:first-child td { border-top:0; }
.expe-cfg td.label { width:42%; }
.expe-cfg td.label small { display:block; color:#94a3b8; margin-top:2px; }
.expe-cfg td.value { width:28%; white-space:nowrap; }
.expe-cfg td.value input { width:90px; background:#0f172a; color:#f8fafc; border:1px solid #475569; border-radius:3px; padding:3px 6px; }
.expe-cfg td.default { color:#94a3b8; }
.expe-cfg tr.computed td { background:#172236; color:#cbd5e1; }
.expe-cfg tr.computed .bad { color:#fca5a5; }
.expe-cfg .actions { display:flex; gap:10px; justify-content:flex-end; margin:0 0 20px; }
.expe-cfg .actions input { padding:5px 14px; cursor:pointer; }
{/literal}</style>

<div class="expe-cfg">
	<h1>{$heading|escape}</h1>


	{if $message}<div class="notice">{$message|escape}</div>{/if}
	{if $errors}
	<div class="errors">{$LNG.expe_cfg_not_saved}
		<ul>{foreach $errors as $error}<li>{$error|escape}</li>{/foreach}</ul>
	</div>
	{/if}

	<form method="post" action="?page=expeditions" id="expe-cfg-form">
	<input type="hidden" name="token" value="{$adm_token}">
	<input type="hidden" name="action" value="save">
	{foreach $groups as $key => $group}
	<div class="card">
		<h2>{$group.title}</h2>
		<table>
		{foreach $group.rows as $row}
		<tr>
			<td class="label"><label title="{$row.help|escape}" for="expe-{$row.field}">{$row.label}</label></td>
			<td class="value"><input type="number" id="expe-{$row.field}" name="{$row.field}" value="{$row.value|escape}" min="{$row.min}" max="{$row.max}" step="{$row.step}" required> {$row.unit}</td>
			<td class="default">{$row.defaultText|escape}</td>
		</tr>
		{/foreach}
		{if $key == 'events'}
		<tr class="computed">
			<td class="label">{$LNG.expe_cfg_calm}</td>
			<td class="value"><span id="expe-calm">{$calmPerMille/10}</span> %</td>
			<td class="default">{$LNG.expe_cfg_computed}</td>
		</tr>
		{elseif $key == 'finds'}
		<tr class="computed">
			<td class="label">{$LNG.expe_cfg_nothing}</td>
			<td class="value"><span id="expe-nothing">{$nothingPct}</span> %</td>
			<td class="default">{$LNG.expe_cfg_computed}</td>
		</tr>
		{/if}
		</table>
	</div>
	{/foreach}
	</form>

	<form method="post" action="?page=expeditions" id="expe-cfg-reset" onsubmit="return confirm('{$LNG.expe_cfg_reset_confirm|escape:'javascript'}');">
	<input type="hidden" name="token" value="{$adm_token}">
	<input type="hidden" name="action" value="reset">
	</form>

	<div class="actions">
		<input type="submit" form="expe-cfg-reset" value="{$LNG.expe_cfg_reset}">
		<input type="submit" form="expe-cfg-form" value="{$LNG.expe_cfg_save}">
	</div>
</div>

<script>{literal}
(function () {
	function num(id) {
		var el = document.getElementById(id);
		var v = el ? parseFloat(String(el.value).replace(',', '.')) : 0;
		return isNaN(v) ? 0 : v;
	}
	function show(id, value, bad) {
		var el = document.getElementById(id);
		if (!el) { return; }
		el.textContent = value;
		el.className = bad ? 'bad' : '';
	}
	function refresh() {
		// The hourly odds are typed in %, one decimal.
		var calm = Math.round((100 - num('expe-black_hole_per_mille') - num('expe-incident_per_mille') - num('expe-pirate_per_mille')
			- num('expe-minor_find_per_mille') - num('expe-flavour_per_mille') - num('expe-mines_per_mille') - num('expe-nebula_per_mille')) * 10) / 10;
		var nothing = 100 - num('expe-find_ships_pct') - num('expe-find_resources_pct');
		show('expe-calm', calm, calm < 0);
		show('expe-nothing', nothing, nothing < 0);
	}
	var form = document.getElementById('expe-cfg-form');
	if (form) {
		form.addEventListener('input', refresh);
		refresh();
	}
})();
{/literal}</script>
{include file="overall_footer.tpl"}
