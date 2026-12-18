{include file="overall_header.tpl"}
<form method="post" class="adm-account-select">
    <input id="accountFilter" type="search" placeholder="Nom ou numéro du joueur" aria-label="Nom ou numéro du joueur">
    <select name="id_u" size="14" required aria-label="Joueur">{$Userlist}</select>
    <p hidden role="status">Aucun joueur trouvé.</p>
    <input type="submit" value="{$button_submit|escape}">
</form>
<script>
(function() {
    const filter = document.getElementById('accountFilter');
    const list = filter.form.elements.id_u;
    const rows = Array.from(list.options);
    function refresh() {
        const query = filter.value.trim().toLowerCase();
        const matches = rows.filter(row => row.value === query || row.text.toLowerCase().includes(query));
        const fragment = document.createDocumentFragment();
        matches.forEach(row => fragment.append(row));
        list.replaceChildren(fragment);
        list.selectedIndex = matches.length === 1 ? 0 : -1;
        filter.form.querySelector('p').hidden = matches.length !== 0;
        filter.form.querySelector('[type=submit]').disabled = !matches.length;
    }
    filter.addEventListener('input', refresh);
    refresh();
})();
</script>
{include file="overall_footer.tpl"}
