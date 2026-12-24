{include file="overall_header.tpl"}
<style>{literal}
.ea { max-width:980px; margin:0 auto; color:#e4e8ee; text-align:left; }
.ea h1 { font-size:20px; margin:0 0 4px; }
.ea .ea-intro { color:#9fb0c0; margin:0 0 12px; }
.ea .ea-banner { padding:10px 12px; margin:0 0 12px; border-radius:6px; background:#121a24; border:1px solid #2b3a4c; color:#c9d4df; }
.ea .ea-banner p { margin:0 0 6px; }
.ea .ea-banner p:last-child { margin:0; }
.ea .ea-banner strong { color:#f0f4f8; }
.ea .ea-notice { padding:9px 12px; margin:0 0 12px; border-radius:6px; background:#12301f; border:1px solid #1f6b3d; color:#dcfce7; }
.ea .ea-notice ul { margin:6px 0 0 18px; padding:0; }
.ea .ea-error { padding:9px 12px; margin:0 0 12px; border-radius:6px; background:#3a1010; border:1px solid #7f1d1d; color:#fee2e2; }
.ea .ea-jump { display:flex; flex-wrap:wrap; gap:6px; margin:0 0 12px; }
.ea .ea-jump a { padding:5px 11px; border-radius:4px; background:#141a21; border:1px solid #26303c; color:#c2ccd6; text-decoration:none; font-size:12px; }
.ea .ea-jump a:hover { background:#1d2c3d; border-color:#5fa8e6; color:#fff; }
.ea .ea-jump small { color:#8796a5; margin-left:4px; }
.ea .adm-card { background:#12171e; border:1px solid #232c37; border-radius:6px; margin:0 0 14px; scroll-margin-top:60px; }
.ea .adm-card-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px; padding:9px 12px; background:#18202a; border-bottom:1px solid #242e3a; border-radius:6px 6px 0 0; }
.ea .adm-card-head h2 { font-size:14px; margin:0; }
.ea .adm-card-head h2 small { font-weight:400; color:#8796a5; margin-left:6px; font-size:12px; }
.ea .ea-bulk { display:flex; gap:6px; }
.ea .ea-bulk button { padding:3px 9px !important; font-size:11.5px !important; font-weight:500 !important; }
.ea .ea-list { list-style:none; margin:0; padding:0; }
.ea .ea-row { display:grid; grid-template-columns:32px minmax(0,1fr) auto auto auto; align-items:center; gap:10px; padding:7px 12px; border-top:1px solid #1e2630; }
.ea .ea-row > label.ea-hit { display:contents; cursor:pointer; }
.ea .ea-row > label.ea-hit > * { cursor:pointer; }
.ea .ea-list li:first-child .ea-row { border-top:0; }
.ea .ea-row:hover { background:#151c25; }
.ea .ea-row.is-changed { background:#1b2533; box-shadow:inset 3px 0 0 #5fa8e6; }
.ea .ea-thumb { width:32px; height:32px; border-radius:5px; object-fit:cover; background:#0c1015; border:1px solid #26303c; display:block; }
.ea .ea-thumb.is-empty { display:flex; align-items:center; justify-content:center; color:#5d6b7a; font-size:10px; }
.ea .ea-name { min-width:0; }
.ea .ea-name strong { display:block; font-weight:600; color:#edf2f7; overflow-wrap:anywhere; }
.ea .ea-meta { display:flex; flex-wrap:wrap; align-items:center; gap:4px 6px; margin-top:2px; font-size:11.5px; color:#8796a5; }
.ea .ea-tag { display:inline-block; padding:0 6px; border-radius:3px; border:1px solid #33465c; background:#152131; color:#a9c7e6; font-size:10.5px; line-height:16px; white-space:nowrap; cursor:help; }
.ea .ea-tag.is-npc, .ea .ea-tag.is-blocked { border-color:#6b4a14; background:#2a1f0d; color:#f5c97a; }
.ea .ea-info { overflow-wrap:anywhere; }
.ea .ea-badge { padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; white-space:nowrap; }
.ea .ea-badge.is-on { background:#12301f; color:#86efac; border:1px solid #1f6b3d; }
.ea .ea-badge.is-off { background:#2a1414; color:#fca5a5; border:1px solid #6b2121; }
.ea .ea-switch { position:relative; display:inline-block; width:38px; height:22px; flex:none; }
.ea .ea-switch input { position:absolute; opacity:0; width:100%; height:100%; margin:0; cursor:pointer; }
.ea .ea-switch span { position:absolute; inset:0; border-radius:11px; background:#3a2020; border:1px solid #6b2121; transition:background .15s; pointer-events:none; }
.ea .ea-switch span::after { content:""; position:absolute; top:2px; left:2px; width:16px; height:16px; border-radius:50%; background:#e4e8ee; transition:transform .15s; }
.ea .ea-switch input:checked + span { background:#1f6b3d; border-color:#2f9a59; }
.ea .ea-switch input:checked + span::after { transform:translateX(16px); }
.ea .ea-switch input:focus-visible + span { outline:2px solid #5fa8e6; outline-offset:2px; }
.ea .ea-vis { display:inline-flex; align-items:center; gap:6px; padding:3px 9px 3px 6px; border-radius:4px; border:1px solid #26303c; background:#10151b; color:#8796a5; font-size:11.5px; white-space:nowrap; cursor:pointer; opacity:.55; transition:opacity .15s, border-color .15s, background .15s; }
.ea .ea-vis:hover { opacity:1; }
.ea .ea-vis input { margin:0; width:14px; height:14px; accent-color:#5fa8e6; cursor:pointer; }
.ea .ea-vis input:focus-visible { outline:2px solid #5fa8e6; outline-offset:2px; }
.ea .ea-row.is-off .ea-vis { opacity:1; color:#c9d4df; border-color:#3b4d63; background:#152131; }
.ea .ea-row.is-off .ea-vis.is-checked { color:#e6f1fb; border-color:#5fa8e6; background:#1a3550; box-shadow:0 0 0 1px rgba(95,168,230,.25); }
.ea .ea-row.is-vis-changed { background:#1b2533; box-shadow:inset 3px 0 0 #5fa8e6; }
.ea .ea-empty { padding:10px 12px; color:#8796a5; }
.ea .ea-savebar { position:sticky; bottom:0; display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-end; gap:10px; padding:10px 12px; margin:0 0 20px; background:#0f141a; border:1px solid #232c37; border-radius:6px; z-index:5; }
.ea .ea-pending { color:#8796a5; margin-right:auto; }
.ea .ea-pending.has-changes { color:#f5c97a; font-weight:600; }
@media (max-width:560px) {
	.ea .ea-row { grid-template-columns:28px minmax(0,1fr) auto; gap:8px; padding:7px 8px; }
	.ea .ea-thumb { width:28px; height:28px; }
	.ea .ea-badge { display:none; }
	.ea .ea-vis { grid-column:2 / 4; grid-row:2; justify-self:start; }
	.ea .ea-savebar input[type="submit"] { width:100%; }
}
{/literal}</style>

<div class="ea">


	{if $error}<div class="ea-error">{$error|escape}</div>{/if}
	{if $message}
	<div class="ea-notice">{$message|escape}
		{if $enabledNames || $disabledNames || $shownNames || $hiddenNames}
		<ul>
			{if $enabledNames}<li>{$LNG.ea_enabled_list} {$enabledNames|escape}</li>{/if}
			{if $disabledNames}<li>{$LNG.ea_disabled_list} {$disabledNames|escape}</li>{/if}
			{if $shownNames}<li>{$LNG.ea_visible_list} {$shownNames|escape}</li>{/if}
			{if $hiddenNames}<li>{$LNG.ea_hidden_list} {$hiddenNames|escape}</li>{/if}
		</ul>
		{/if}
	</div>
	{/if}

	<nav class="ea-jump" aria-label="{$LNG.ea_title|escape}">
		{foreach $sections as $key => $section}
		<a href="#ea-{$key}">{$section.title|escape}<small>{$section.count|escape}</small></a>
		{/foreach}
	</nav>

	<form method="post" action="?page=activation" id="ea-form"
		data-pending="{$LNG.ea_pending|escape:'html'}"
		data-none="{$LNG.ea_no_pending|escape:'html'}"
		data-confirm="{$LNG.ea_confirm|escape:'html'}"
		data-on="{$LNG.ea_status_on|escape:'html'}"
		data-off="{$LNG.ea_status_off|escape:'html'}">
	<input type="hidden" name="token" value="{$adm_token}">
	{foreach $sections as $key => $section}
	<section class="adm-card" id="ea-{$key}">
		<div class="adm-card-head">
			<h2>{$section.title|escape}<small>{$section.count|escape}</small></h2>
			{if $section.rows && $canChange}
			<div class="ea-bulk">
				<button type="button" data-ea-bulk="{$key}" data-ea-value="1">{$LNG.ea_all_on}</button>
				<button type="button" data-ea-bulk="{$key}" data-ea-value="0">{$LNG.ea_all_off}</button>
			</div>
			{/if}
		</div>
		{if $section.rows}
		<ul class="ea-list">
			{foreach $section.rows as $row}
			<li>
				<div class="ea-row{if !$row.enabled} is-off{/if}">
					<label class="ea-hit" for="ea-el-{$row.id}">
						{if $row.image}<img class="ea-thumb" src="{$row.image|escape}" alt="" width="32" height="32" loading="lazy">{else}<span class="ea-thumb is-empty">#</span>{/if}
						<span class="ea-name">
							<strong>{$row.name|escape}</strong>
							<span class="ea-meta">
								<span>#{$row.id}</span>
								{foreach $row.tags as $tag}<span class="ea-tag is-{$tag.key}" title="{$tag.help|escape}">{$tag.label|escape}</span>{/foreach}
								{if $row.blockedBy}<span class="ea-tag is-blocked" title="{$LNG.ea_blocked_help|escape}">{$LNG.ea_blocked_by} {$row.blockedBy|escape}</span>{/if}
								{if $row.requires}<span class="ea-info">{$row.requires|escape}</span>{/if}
							</span>
						</span>
					</label>
					<label class="ea-vis{if $row.visible} is-checked{/if}" title="{$LNG.ea_visible_help|escape}">
						<input type="checkbox" id="ea-vis-{$row.id}" name="visible[]" value="{$row.id}" data-ea-visible="{$key}" data-ea-initial="{if $row.visible}1{else}0{/if}"{if $row.visible} checked{/if}{if !$canChange} disabled{/if}>
						<span>{$LNG.ea_visible_label}</span>
					</label>
					<label class="ea-hit" for="ea-el-{$row.id}">
						<span class="ea-badge {if $row.enabled}is-on{else}is-off{/if}">{if $row.enabled}{$LNG.ea_status_on}{else}{$LNG.ea_status_off}{/if}</span>
					</label>
					<span class="ea-switch">
						<input type="hidden" name="shown[]" value="{$row.id}">
						<input type="checkbox" id="ea-el-{$row.id}" name="enabled[]" value="{$row.id}" data-ea-section="{$key}" data-ea-initial="{if $row.enabled}1{else}0{/if}"{if $row.enabled} checked{/if}{if !$canChange} disabled{/if} aria-label="{$row.name|escape}">
						<span></span>
					</span>
				</div>
			</li>
			{/foreach}
		</ul>
		{else}
		<div class="ea-empty">{$LNG.ea_empty}</div>
		{/if}
	</section>
	{/foreach}

	{if $canChange}
	<div class="ea-savebar">
		<span class="ea-pending" id="ea-pending">{$LNG.ea_no_pending}</span>
		<input type="submit" value="{$LNG.ea_save|escape:'html'}">
	</div>
	{/if}
	</form>
</div>

<script>{literal}
(function () {
	var form = document.getElementById('ea-form');
	if (!form) { return; }
	var boxes = form.querySelectorAll('input[type="checkbox"][data-ea-section]');
	var visBoxes = form.querySelectorAll('input[type="checkbox"][data-ea-visible]');
	var pending = document.getElementById('ea-pending');

	function isChanged(box) {
		return box.checked !== (box.getAttribute('data-ea-initial') === '1');
	}
	function counts() {
		var on = 0, off = 0, vis = 0;
		for (var i = 0; i < boxes.length; i++) {
			if (isChanged(boxes[i])) {
				if (boxes[i].checked) { on++; } else { off++; }
			}
		}
		for (var v = 0; v < visBoxes.length; v++) {
			if (isChanged(visBoxes[v])) { vis++; }
		}
		return { on: on, off: off, vis: vis };
	}
	function fill(text, c) {
		return text.replace('{on}', c.on).replace('{off}', c.off).replace('{vis}', c.vis).replace('{total}', c.on + c.off + c.vis);
	}
	function paint(box) {
		var row = box.closest('.ea-row');
		var badge = row ? row.querySelector('.ea-badge') : null;
		if (row) {
			row.classList.toggle('is-changed', isChanged(box));
			row.classList.toggle('is-off', !box.checked);
		}
		if (badge) {
			badge.className = 'ea-badge ' + (box.checked ? 'is-on' : 'is-off');
			badge.textContent = form.getAttribute(box.checked ? 'data-on' : 'data-off');
		}
	}
	function paintVis(box) {
		var row = box.closest('.ea-row');
		var label = box.closest('.ea-vis');
		if (row) { row.classList.toggle('is-vis-changed', isChanged(box)); }
		if (label) { label.classList.toggle('is-checked', box.checked); }
	}
	function refresh() {
		var c = counts();
		var changed = c.on + c.off + c.vis > 0;
		pending.textContent = changed ? fill(form.getAttribute('data-pending'), c) : form.getAttribute('data-none');
		pending.classList.toggle('has-changes', changed);
	}

	form.addEventListener('change', function (event) {
		if (!event.target) { return; }
		if (event.target.hasAttribute('data-ea-section')) {
			paint(event.target);
			refresh();
		} else if (event.target.hasAttribute('data-ea-visible')) {
			paintVis(event.target);
			refresh();
		}
	});
	var bulk = form.querySelectorAll('[data-ea-bulk]');
	for (var b = 0; b < bulk.length; b++) {
		bulk[b].addEventListener('click', function () {
			var section = this.getAttribute('data-ea-bulk');
			var value = this.getAttribute('data-ea-value') === '1';
			for (var i = 0; i < boxes.length; i++) {
				if (boxes[i].getAttribute('data-ea-section') === section) {
					boxes[i].checked = value;
					paint(boxes[i]);
				}
			}
			refresh();
		});
	}
	form.addEventListener('submit', function (event) {
		var c = counts();
		if (c.on + c.off + c.vis > 0 && !window.confirm(fill(form.getAttribute('data-confirm'), c))) {
			event.preventDefault();
		}
	});
})();
{/literal}</script>
{include file="overall_footer.tpl"}
