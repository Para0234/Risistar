{include file="overall_header.tpl"}
<link rel="stylesheet" href="./styles/resource/css/admin/fleetMap.css?v={$REV}">
<div class="fmap" id="fmap" data-config="{$config|json|escape}">
	<div class="fmap-bar">
		<div class="fmap-group" id="fmapRange">
			<button type="button" data-range="0" class="is-active">{$LNG.fm_live}</button>
			<button type="button" data-range="1">24 h</button>
			<button type="button" data-range="7">{$LNG.fm_week}</button>
		</div>
		<div class="fmap-group" id="fmapGalaxy"></div>
		<input type="search" id="fmapSearch" list="fmapNames" placeholder="{$LNG.fm_search}" aria-label="{$LNG.fm_search}">
		<datalist id="fmapNames"></datalist>
		<div class="fmap-group fmap-kinds" id="fmapKinds"></div>
	</div>
	<div class="fmap-body">
		<div class="fmap-stage">
			<canvas id="fmapCanvas" tabindex="0" aria-label="{$LNG.fm_map}"></canvas>
			<div class="fmap-legend"><span class="lair">{$LNG.fm_text.lair}</span><span class="mobile">{$LNG.cm_mobile}</span><span class="bastion">{$LNG.cm_bastion}</span></div>
			<div class="fmap-tip" id="fmapTip" hidden></div>
			<div class="fmap-zoom">
				<button type="button" data-zoom="1" aria-label="{$LNG.fm_zoom_in}">+</button>
				<button type="button" data-zoom="-1" aria-label="{$LNG.fm_zoom_out}">−</button>
				<button type="button" data-zoom="0" aria-label="{$LNG.fm_zoom_all}">⤢</button>
			</div>
			<div class="fmap-state" id="fmapState" role="status"></div>
		</div>
		<aside class="fmap-side" id="fmapSide"></aside>
	</div>
	<div class="fmap-time" id="fmapTime" hidden>
		<button type="button" id="fmapPlay" aria-label="{$LNG.fm_play}">▶</button>
		<select id="fmapSpeed" aria-label="{$LNG.fm_speed}">
			<option value="60">1 min/s</option>
			<option value="600" selected>10 min/s</option>
			<option value="3600">1 h/s</option>
			<option value="14400">4 h/s</option>
		</select>
		<output id="fmapClock"></output>
		<canvas id="fmapLine" tabindex="0" role="slider" aria-label="{$LNG.fm_timeline}"></canvas>
	</div>
</div>
<script src="./scripts/admin/fleetMap.js?v={$REV}"></script>
{include file="overall_footer.tpl"}
