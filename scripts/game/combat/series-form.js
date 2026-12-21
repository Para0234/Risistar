// Combat simulator form: one column per side, its chips pick the fleet (ACS slot) the column shows.
(() => {
    'use strict';
    const form = document.querySelector('form.sim-form');
    if (!form) return;
    const {labels: {page: p}, dock} = JSON.parse(document.getElementById('sim-data').textContent);
    const table = form.querySelector('.sim-grid');
    const search = form.querySelector('.sim-search'), present = form.querySelector('.sim-present');
    // "Tous les vaisseaux": the units out of the season, kept for the next visits.
    const all = form.querySelector('.sim-allunits');
    try { if (all) all.checked = localStorage.getItem('sim-all-units') === '1'; } catch {}
    const chips = [0, 1].map(side => form.querySelector(`.sim-chips[data-side="${side}"]`));
    const fmt = new Intl.NumberFormat('fr-FR');
    const speeds = [];
    const shown = [0, 0];
    const slots = () => Number(form.elements.slots.value);
    const moon = () => Number(form.elements.planettype.value) === 3;
    const norm = text => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const escape = text => String(text).replaceAll('&', '&amp;').replaceAll('<', '&lt;');
    // Same reading as the simulation: spaces and dotted thousands are separators.
    const count = input => {
        const raw = input.value.trim().replace(/\s/g, '');
        return Number(/^\d{1,3}(\.\d{3})+$/.test(raw) ? raw.replaceAll('.', '') : raw);
    };
    const pretty = input => {
        const n = count(input);
        if (input.value.trim() !== '' && Number.isSafeInteger(n)) input.value = fmt.format(n);
        input.classList.toggle('sim-zero', !n);
    };
    const fleetName = (side, slot) => side
        ? (slot ? p.ally.replace('%d', slot) : (moon() ? p.moon : p.planet))
        : p.fleet.replace('%d', slot + 1);
    const units = (side, slot, scope = table) =>
        scope.querySelectorAll(`.sim-unit td[data-side="${side}"] > .sim-n[data-slot="${slot}"]`);
    const used = (side, slot) => [...units(side, slot)].some(input => count(input) > 0);

    const open = (body, on) => {
        body.classList.toggle('is-collapsed', !on);
        body.querySelector('.sim-fold').setAttribute('aria-expanded', String(on));
    };
    function show(side, slot) {
        shown[side] = slot;
        const chip = chips[side].querySelector(`.sim-chip[data-slot="${slot}"]`);
        chip.hidden = false;
        for (const other of chips[side].querySelectorAll('.sim-chip[data-slot]')) {
            other.setAttribute('aria-pressed', String(other === chip));
        }
        for (const cell of table.querySelectorAll(`td.v[data-side="${side}"]`)) {
            let any = false;
            for (const field of cell.querySelectorAll(':scope > .sim-slot')) {
                const on = Number(field.dataset.slot) === slot;
                field.hidden = !on;
                any ||= on;
            }
            cell.classList.toggle('is-empty', !any);
        }
        if (side) table.classList.toggle('sim-ally', slot > 0);
        refresh();
        filter();
    }
    // A new ACS slot for both sides, shown only on the side that asked for it.
    function create() {
        const n = slots();
        for (const cell of table.querySelectorAll('td.v:not(.sim-planet-only)')) {
            const first = cell.querySelector(':scope > .sim-slot[data-slot="0"]');
            if (!first) continue;
            const copy = first.cloneNode(true);
            copy.dataset.slot = n;
            copy.hidden = true;
            copy.removeAttribute('data-percent');
            copy.removeAttribute('title');
            copy.querySelector('.sim-unknown')?.remove();
            for (const input of copy.matches('input') ? [copy] : copy.querySelectorAll('input')) {
                input.name = input.name.replace(/^(battle\w+)\[0\]/, `$1[${n}]`);
                input.disabled = false;
                input.value = '0';
                if (input.matches('.sim-n')) pretty(input);
            }
            cell.insertBefore(copy, cell.querySelector(':scope > .no'));
        }
        for (const side of [0, 1]) {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'sim-chip';
            chip.dataset.slot = n;
            chip.hidden = true;
            chip.textContent = fleetName(side, n);
            chips[side].insertBefore(chip, chips[side].querySelector('.sim-chip-add'));
        }
        form.elements.slots.value = n + 1;
    }
    function add(side) {
        const next = chips[side].querySelectorAll('.sim-chip[data-slot]:not([hidden])').length;
        if (next >= slots()) create();
        show(side, next);
        form.dispatchEvent(new Event('input'));
    }

    function refresh() {
        for (const row of table.querySelectorAll('tr.sim-unit')) {
            row.classList.toggle('has', [0, 1].some(side => [...units(side, shown[side], row)].some(input => count(input) > 0)));
        }
        for (const body of table.querySelectorAll('tbody.sim-group')) {
            for (const side of [0, 1]) {
                const cell = body.querySelector(`.sim-group-head td[data-side="${side}"]`);
                const fields = body.querySelectorAll(`td[data-side="${side}"] > .sim-n[data-slot="${shown[side]}"]`);
                const percent = body.querySelector(`td[data-side="${side}"] > .sim-tech-row[data-slot="${shown[side]}"][data-percent]`);
                const total = [...fields].reduce((sum, input) => sum + (count(input) || 0), 0);
                cell.innerHTML = fields.length ? '<b>' + fmt.format(total) + '</b>' : percent ? '(%)' : '';
            }
        }
        const attackers = 1 + [...Array(slots()).keys()].filter(slot => slot && used(0, slot)).length;
        const allies = [...Array(slots()).keys()].filter(slot => slot && used(1, slot)).length;
        const target = moon() ? p.theMoon : p.thePlanet;
        const defence = !allies ? target : (allies === 1 ? p.oneAlly : p.allies).replace('%1', target).replace('%2', allies);
        form.querySelector('.sim-sum').innerHTML = p.against
            .replace('%1', '<b class="att">' + escape(attackers === 1 ? p.oneFleet : p.fleets.replace('%d', attackers)) + '</b>')
            .replace('%2', '<b class="def">' + escape(defence) + '</b>');
    }
    function filter() {
        const query = norm(search.value.trim()), only = present.checked;
        for (const body of table.tBodies) {
            const rows = body.querySelectorAll('tr.sim-unit');
            let hits = 0;
            for (const row of rows) {
                row.dataset.name ??= norm(row.cells[0].textContent.trim());
                const off = row.classList.contains('sim-off') && !all?.checked && !row.classList.contains('has');
                const hide = off || (query && !row.dataset.name.includes(query)) || (only && !row.classList.contains('has'));
                row.hidden = Boolean(hide);
                if (!hide) hits++;
            }
            body.hidden = Boolean(rows.length && !hits);
            if (query && hits) open(body, true);
        }
    }

    table.addEventListener('click', e => {
        const head = e.target.closest('tr.sim-group-head');
        if (head) open(head.parentNode, head.parentNode.classList.contains('is-collapsed'));
    });
    for (const side of [0, 1]) {
        chips[side].addEventListener('click', e => {
            const chip = e.target.closest('.sim-chip');
            if (!chip) return;
            if (chip.classList.contains('sim-chip-add')) add(side);
            else show(side, Number(chip.dataset.slot));
        });
    }
    form.querySelector('.sim-tools-row').addEventListener('click', e => {
        const fold = e.target.closest('[data-fold]');
        if (fold) for (const body of table.querySelectorAll('tbody.sim-group')) open(body, fold.dataset.fold === '1');
    });
    form.addEventListener('click', e => {
        const clear = e.target.closest('[data-clear]');
        if (clear) {
            const side = Number(clear.dataset.clear);
            if (!side) delete speeds[shown[0]];
            for (const input of units(side, shown[side])) { input.value = '0'; pretty(input); }
            refresh();
        }
        const tab = e.target.closest('.sim-phone-tabs [data-show]');
        if (tab) {
            for (const button of tab.parentNode.children) button.setAttribute('aria-pressed', String(button === tab));
            form.classList.toggle('show-0', tab.dataset.show === '0');
            form.classList.toggle('show-1', tab.dataset.show === '1');
        }
    });
    // "Ma défense": the planet's ships, defences and resources, the player's techs and bonuses, in the shown defender.
    form.querySelector('#dock-defence').addEventListener('click', () => {
        const slot = shown[1];
        for (const input of form.querySelectorAll(`[name^="battleinput[${slot}][1]["]`)) {
            const id = input.name.match(/\[(\d+)\]$/)[1];
            input.value = (id >= 109 && id <= 111 ? dock[id] : dock.defence[id]) ?? 0;
            if (input.matches('.sim-n')) pretty(input);
        }
        for (const input of form.querySelectorAll(`[name^="battlebonus[${slot}][1]["]`)) {
            input.disabled = false;
            input.value = dock.bonus[input.name.match(/\[(\d+)\]$/)[1]] ?? 0;
        }
        for (const row of table.querySelectorAll(`td[data-side="1"] > .sim-tech-row[data-slot="${slot}"]`)) {
            row.removeAttribute('data-percent');
            row.querySelector('.sim-unknown')?.remove();
        }
        for (const body of table.querySelectorAll('tbody.sim-group:not(.sim-open)')) {
            if (body.querySelector(`td[data-side="1"] > .sim-n[data-slot="${slot}"]:not(.sim-zero)`)) open(body, true);
        }
        refresh();
        filter();
        form.dispatchEvent(new Event('input'));
    });
    form.querySelector('#sim-reset').addEventListener('click', () => {
        speeds.length = 0;
        for (const input of form.querySelectorAll('.sim-n, .sim-lv')) input.value = '0';
        for (const input of form.querySelectorAll('.sim-n')) pretty(input);
        refresh();
        filter();
        form.dispatchEvent(new Event('input'));
    });
    form.addEventListener('input', e => {
        if (e.target.matches?.('.sim-n')) e.target.classList.toggle('sim-zero', !count(e.target));
        refresh();
    });
    form.addEventListener('change', e => { if (e.target.matches('.sim-n')) filter(); });
    form.addEventListener('focusin', e => {
        if (e.target.matches('.sim-n') && Number.isSafeInteger(count(e.target))) e.target.value = String(count(e.target));
    });
    form.addEventListener('focusout', e => { if (e.target.matches('.sim-n')) pretty(e.target); });
    search.addEventListener('input', filter);
    present.addEventListener('change', filter);
    all?.addEventListener('change', () => {
        try { localStorage.setItem('sim-all-units', all.checked ? '1' : '0'); } catch {}
        filter();
    });
    // Planet or moon: the target the spy report is looked for, and the one fought.
    const type = document.querySelector('.sim-type');
    type?.addEventListener('click', e => {
        const button = e.target.closest('[data-type]');
        if (!button) return;
        for (const other of type.children) other.setAttribute('aria-pressed', String(other === button));
        type.closest('form').elements.planettype.value = form.elements.planettype.value = button.dataset.type;
        chips[1].querySelector('.sim-chip[data-slot="0"]').textContent = fleetName(1, 0);
        refresh();
    });

    for (const input of form.querySelectorAll('.sim-n')) pretty(input);
    for (const side of [0, 1]) {
        let last = 0;
        for (let slot = 1; slot < slots(); slot++) if (used(side, slot)) last = slot;
        for (const chip of chips[side].querySelectorAll('.sim-chip[data-slot]')) chip.hidden = Number(chip.dataset.slot) > last;
    }
    // Groups open with units in them.
    for (const body of table.querySelectorAll('tbody.sim-group:not(.sim-open)')) {
        open(body, [...body.querySelectorAll('.sim-n')].some(input => count(input) > 0));
    }
    show(0, 0);
    show(1, 0);

    window.simForm = {
        fleetName,
        attackChoices(attackers) {
            const fleets = Object.entries(attackers).filter(([, fleet]) => Object.keys(fleet.unit).length);
            return fleets.map(([slot, fleet]) => ({
                name: fleets.length === 1 ? 'Flotte simulée' : fleetName(0, Number(slot)),
                ships: {...fleet.unit},
                speed: speeds[slot] || 10,
            }));
        },
        loadAttack(preset) {
            const slot = shown[0];
            const fields = [...units(0, slot)];
            const key = id => `battleinput[${slot}][0][${id}]`;
            if (!Object.keys(preset.ships).every(id => fields.includes(form.elements[key(id)]))) {
                return RisistarDialog.alert('Un vaisseau de ce raccourci est absent du simulateur.');
            }
            speeds[slot] = preset.speed;
            for (const input of fields) {
                const id = input.name.match(/\[(\d+)\]$/)[1];
                input.value = preset.ships[id] || 0;
                pretty(input);
                if (count(input)) open(input.closest('tbody'), true);
            }
            refresh();
            filter();
        },
        // "Ma flotte": the player's fleet, techs and bonuses as the first attacking fleet.
        docked() {
            delete speeds[0];
            for (const input of form.querySelectorAll('.sim-n')) pretty(input);
            for (const row of table.querySelectorAll('td[data-side="0"] > .sim-tech-row[data-slot="0"]')) row.removeAttribute('data-percent');
            for (const body of table.querySelectorAll('tbody.sim-group:not(.sim-open)')) {
                if (body.querySelector('td[data-side="0"] > .sim-n[data-slot="0"]:not(.sim-zero)')) open(body, true);
            }
            show(0, 0);
        },
    };
})();
