<link rel="stylesheet" href="styles/resource/css/ingame/attackPresets.css?v={$REV}-2">
<dialog id="attack-choice" aria-labelledby="attack-title" data-key="{$fleetPresetKey|escape}">
	<form method="dialog"><button aria-label="Fermer">×</button></form>
	<strong id="attack-title"></strong>
	<a id="attack-manual">Choisir ma flotte</a>
	<div id="attack-options"></div>
</dialog>
<script defer src="scripts/game/attackPresets.js?v={$REV}-2"></script>
