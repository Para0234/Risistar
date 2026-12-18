<nav class="ally-tabs" aria-label="{$LNG.al_manage_alliance|escape:'html'}">
	{if $rights.ADMIN}<a class="ally-tab{if $allyNav == 'overview'} is-active{/if}" href="game.php?page=alliance&amp;mode=admin"{if $allyNav == 'overview'} aria-current="page"{/if}>{$LNG.al_nav_overview}</a>{/if}
	{if $rights.MANAGEUSERS}<a class="ally-tab{if $allyNav == 'members'} is-active{/if}" href="game.php?page=alliance&amp;mode=admin&amp;action=members"{if $allyNav == 'members'} aria-current="page"{/if}>{$LNG.al_nav_members}</a>{/if}
	{if $rights.RANKS}<a class="ally-tab{if $allyNav == 'permissions'} is-active{/if}" href="game.php?page=alliance&amp;mode=admin&amp;action=permissions"{if $allyNav == 'permissions'} aria-current="page"{/if}>{$LNG.al_nav_ranks}</a>{/if}
	{if $rights.SEEAPPLY && $rights.MANAGEAPPLY}<a class="ally-tab{if $allyNav == 'apply'} is-active{/if}" href="game.php?page=alliance&amp;mode=admin&amp;action=mangeApply"{if $allyNav == 'apply'} aria-current="page"{/if}>{$LNG.al_nav_applies}</a>{/if}
	{if $rights.DIPLOMATIC}<a class="ally-tab{if $allyNav == 'diplomacy'} is-active{/if}" href="game.php?page=alliance&amp;mode=admin&amp;action=diplomacy"{if $allyNav == 'diplomacy'} aria-current="page"{/if}>{$LNG.al_nav_diplomacy}</a>{/if}
	<a class="ally-tab ally-tab--back" href="game.php?page=alliance"><span aria-hidden="true">&larr;</span> {$LNG.al_back}</a>
</nav>
