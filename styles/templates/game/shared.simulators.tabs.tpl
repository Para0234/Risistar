<nav class="sim-menu{if $tool} compact{/if}">
	{foreach $menu as $key=>$icon}
	<a class="card{if $key == $tool} selected{/if}" href="game.php?page=battleSimulator{if $key != 'combat'}&amp;mode=tools&amp;tool={$key}{/if}">
		<img src="{$dpath}gebaeude/{$icon}?v={$REV}" alt=""><strong>{$labels.$key}</strong>
	</a>
	{/foreach}
</nav>
