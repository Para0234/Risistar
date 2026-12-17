<div id="page">
	
	<div id="header">
		<div id="headerTable">
			<div class="header-planet">
				<div id="planetImage">
					<img class="planet-sphere sphere-v{$current_pid % 4}" src="{$dpath}planeten/small/s_{$image}.png?v={$REV}" width="50" height="50" alt="">
				</div>
				{if !empty($planetListStyle) && count($PlanetList) == 1}
				<div id="planetSelectorWrapper" class="planet-select-s20 planet-select-single">
					<span class="ps-single">{$PlanetList[0].label|escape:'html'}</span>
				</div>
				{elseif !empty($planetListStyle)}
				<div id="planetSelectorWrapper" class="planet-select-s20">
					<label for="planetSelector"></label>
					<select id="planetSelector" data-planet-list="1" data-thumb="{$dpath}planeten/small/s_" data-thumb-query="?v={$REV}" data-moon-label="{$LNG.fcm_moon|escape:'html'}">
						{foreach $PlanetList as $entry}
						<option value="{$entry.id}"{if $entry.id == $current_pid} selected="selected"{/if} data-type="{$entry.type}" data-nested="{if $entry.nested}1{else}0{/if}" data-name="{$entry.name|escape:'html'}" data-coords="{$entry.coords}" data-image="{$entry.image|escape:'html'}">{$entry.label|escape:'html'}</option>
						{/foreach}
					</select>
					<script src="scripts/game/planetList.js?v={$REV}"></script>
				</div>
				{else}
				<div id="planetSelectorWrapper">
					<label for="planetSelector"></label>
					<select id="planetSelector">
						{html_options options=$PlanetSelect selected=$current_pid}
					</select>
				</div>
				{/if}
			</div>
			<div id="resourceWrapper">
				<div id="resourceTable">
					{foreach $resourceTable as $resourceID => $resourceData}
					<div class="res-chip">
						<img src="{$dpath}images/{$resourceData.name}.png?v={$REV}" alt="" width="42" height="22">
						<span class="res_name">{$LNG.tech.$resourceID}</span>
						{if $shortlyNumber}
							{if !isset($resourceData.current)}
							{$resourceData.current = $resourceData.max + $resourceData.used}
							<span class="res_current tooltip" data-tooltip-content="{$resourceData.current|number}&nbsp;/&nbsp;{$resourceData.max|number}"><span{if $resourceData.current < 0} class="res_negative"{/if}>{shortly_number($resourceData.current)}&nbsp;/&nbsp;{shortly_number($resourceData.max)}</span></span>
							{else}
							<span class="res_current tooltip" id="current_{$resourceData.name}" data-real="{$resourceData.current}" data-production="{$resourceData.production|default:0}" data-tooltip-content="{$resourceData.current|number}">{shortly_number($resourceData.current)}</span>
							{if isset($resourceData.max)}
							<span class="res_max tooltip" id="max_{$resourceData.name}" data-real="{$resourceData.max}" data-tooltip-content="{$resourceData.max|number}">{shortly_number($resourceData.max)}</span>
							{/if}
							{/if}
						{else}
							{if !isset($resourceData.current)}
							{$resourceData.current = $resourceData.max + $resourceData.used}
							<span class="res_current"><span{if $resourceData.current < 0} class="res_negative"{/if}>{$resourceData.current|number}&nbsp;/&nbsp;{$resourceData.max|number}</span></span>
							{else}
							<span class="res_current" id="current_{$resourceData.name}" data-real="{$resourceData.current}" data-production="{$resourceData.production|default:0}">{$resourceData.current|number}</span>
							{if isset($resourceData.max)}
							<span class="res_max" id="max_{$resourceData.name}" data-real="{$resourceData.max}">{$resourceData.max|number}</span>
							{/if}
							{/if}
						{/if}
					</div>
					{/foreach}
				</div>
			</div>
		</div>
		{if !$vmode}
		<script type="text/javascript">
		var viewShortlyNumber	= {$shortlyNumber|json};
		var vacation			= {$vmode};
        $(function() {
		{foreach $resourceTable as $resourceID => $resourceData}
		{if isset($resourceData.production)}
            resourceTicker({
                available: {$resourceData.current|json},
                limit: [0, {$resourceData.max|json}],
                production: {$resourceData.production|json},
                valueElem: "current_{$resourceData.name}"
            }, true);
		{/if}
		{/foreach}
        });
		</script>
        <script src="scripts/game/topnav.js?v={$REV}"></script>
        {if $hasGate}<script src="scripts/game/gate.js?v={$REV}"></script>{/if}
		{/if}
	</div>
	{if $closed}
	<div class="infobox">{$LNG.ov_closed}</div>
	{elseif $delete}
	<div class="infobox">{$delete}</div>
	{elseif $vacation}
	<div class="infobox">{$LNG.tn_vacation_mode} {$vacation}</div>
	{/if}
