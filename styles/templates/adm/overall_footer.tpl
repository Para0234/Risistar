{if $adm_show_shell}
		</main>
	</div>
</div>
<script type="text/javascript">
{literal}
$(function() {
	// Same page in the other universe, without the action of the current URL (mode, action, id...):
	// only the page and the session id, which some pages ask for, are kept.
	$('#universe').on('change', function() {
		var current = new URL(window.location.href);
		var url = new URL(current.origin + current.pathname);
		['page', 'sid'].forEach(function(key) {
			if (current.searchParams.has(key)) {
				url.searchParams.set(key, current.searchParams.get(key));
			}
		});
		url.searchParams.set('uni', $(this).val());
		url.searchParams.set('token', '{/literal}{$adm_token}{literal}');
		window.location.href = url.toString();
	});
    const shell = document.getElementById('admShell');
    const toggle = document.getElementById('admMenuToggle');
    const filter = document.getElementById('admFilter');
    const sidebar = document.getElementById('admSidebar');
    const mobile = matchMedia('(max-width: 960px)');
    const active = sidebar.querySelector('a.is-active');
    if (active) {
        active.setAttribute('aria-current', 'page');
        const title = active.firstChild.textContent.trim();
        document.querySelector('.adm-topbar-title').textContent = title;
        document.title = title + ' · ' + document.title;
        if (active.offsetTop > sidebar.clientHeight - 60) sidebar.scrollTop = active.offsetTop - 140;
    }
    function drawer(open) {
        shell.classList.toggle('is-nav-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        sidebar.inert = mobile.matches && !open;
        document.querySelector('.adm-main').inert = open;
        if (open) filter.focus();
        else if (mobile.matches && document.activeElement === document.body) toggle.focus({preventScroll:true});
    }
    sidebar.inert = mobile.matches;
    mobile.addEventListener('change', () => { if (shell.classList.contains('is-nav-open')) drawer(false); else sidebar.inert = mobile.matches; });
    toggle.onclick = () => drawer(true);
    $('#admSidebarClose, #admBackdrop').on('click', () => drawer(false));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && shell.classList.contains('is-nav-open')) drawer(false);
    });
    const fold = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const groups = [...sidebar.querySelectorAll('.adm-nav-group')];
    function searchMenu() {
        const query = fold(filter.value.trim());
        groups.forEach(group => {
            const heading = group.querySelector('.adm-nav-heading').textContent;
            group.querySelectorAll('li').forEach(item => {
                item.hidden = !fold(heading + ' ' + item.textContent + ' ' + (item.dataset.keywords || '')).includes(query);
            });
            group.hidden = !group.querySelector('li:not([hidden])');
        });
        document.getElementById('admNoMatch').hidden = groups.some(group => !group.hidden);
        if (query) sidebar.scrollTop = 0;
    }
    filter.addEventListener('input', searchMenu);
    searchMenu();

    const main = document.querySelector('.adm-content');
    if (['config', 'configuni'].includes(document.body.id)) {
        const jump = document.createElement('select');
        jump.setAttribute('aria-label', 'Rubrique');
        jump.add(new Option('Aller à…', ''));
        main.querySelectorAll('tr > th:first-child').forEach(cell => {
            const text = cell.textContent.trim();
            if (!text) return;
            cell.id = 'section-' + jump.length;
            jump.add(new Option(text, cell.id));
        });
        jump.onchange = () => {
            if (jump.value) document.getElementById(jump.value).scrollIntoView();
        };
        if (jump.length > 2) main.prepend(jump);
    }
    main.querySelectorAll('table').forEach(table => {
        if (table.parentElement.closest('table') || table.closest('.adm-scroll')) return;
        if (table.closest('.scroll, .table-wrap')) return;
        const wrap = document.createElement('div');
        wrap.className = 'adm-scroll';
        table.before(wrap);
        wrap.append(table);
    });
});
{/literal}
</script>
{/if}
</body>
</html>
