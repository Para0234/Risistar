<div class="container">
	<footer>
		<p class="pull-right"><a href="#">{$LNG.back_to_top|default:'Haut de page'}</a></p>
		<p>© {$smarty.now|date_format:'%Y'} {$gameName} · Basé sur 2Moons · <a href="https://github.com/Para0234/Risistar" target="_blank" rel="noopener">GitHub</a></p>
	</footer>
</div>
<div id="dialog" style="display:none;"></div>
<script>
var LoginConfig = {
    'isMultiUniverse': {$isMultiUniverse|json},
	'unisWildcast': {$unisWildcast|json},
	'referralEnable' : {$referralEnable|json},
	'basePath' : {$basepath|json}
};
</script>
{if $analyticsEnable}
<script type="text/javascript" src="http://www.google-analytics.com/ga.js"></script>
<script type="text/javascript">
try{
var pageTracker = _gat._getTracker("{$analyticsUID}");
pageTracker._trackPageview();
} catch(err) {}</script>
{/if}
</body>
</html>