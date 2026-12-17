(() => {
    'use strict';
    const form = document.querySelector('form.ed');
    if (!form) return;

    // Keep tips usable by touch and keyboard as well as by mouse.
    const tip = document.createElement('div');
    tip.className = 'ed-tooltip';
    tip.id = 'ed-tooltip';
    tip.role = 'tooltip';
    tip.hidden = true;
    document.body.append(tip);
    for (const control of form.querySelectorAll('.ed-tip')) {
        const show = () => {
            tip.textContent = control.dataset.tooltipContent;
            tip.hidden = false;
            const r = control.getBoundingClientRect();
            tip.style.left = Math.max(8, Math.min(r.left, innerWidth - tip.offsetWidth - 8)) + 'px';
            tip.style.top = (r.top > tip.offsetHeight + 10 ? r.top - tip.offsetHeight - 6 : r.bottom + 6) + 'px';
        };
        control.setAttribute('aria-describedby', tip.id);
        control.addEventListener('focus', show);
        control.addEventListener('mouseenter', show);
        control.addEventListener('mouseleave', () => tip.hidden = true);
        control.addEventListener('blur', () => tip.hidden = true);
        if (control.matches('a')) control.onclick = event => event.preventDefault();
    }
    document.addEventListener('scroll', () => tip.hidden = true, true);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') tip.hidden = true; });

    for (const row of form.querySelectorAll('tr')) {
        const label = row.cells[0].textContent.trim();
        for (const field of row.querySelectorAll('input, select, textarea')) {
            field.setAttribute('aria-label', field.dataset.tooltipContent || label);
        }
    }
    // Quick editors save in place, then refresh the window that opened them.
    if (form.dataset.send) {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const buttons = form.querySelectorAll('[type=submit]');
            buttons.forEach(button => button.disabled = true);
            let message = 'Enregistrement impossible.';
            try {
                const response = await fetch(form.dataset.send, {method: 'POST', body: new URLSearchParams(new FormData(form))});
                const text = await response.text();
                if (response.ok && !/<html|<!doctype/i.test(text)) {
                    await RisistarDialog.alert(text);
                    if (window.opener && !window.opener.closed) window.opener.location.reload();
                    window.close();
                    return;
                }
                if (response.status === 422) message = text;
                else if (response.ok) message = 'Réponse inattendue.';
            } catch (error) {}
            RisistarDialog.alert(message);
            buttons.forEach(button => button.disabled = false);
        });
    }
    const save = form.querySelector('.ed-actions [type=submit]');
    if (!save) return;
    const operation = form.querySelector('.ed-operation');
    const targets = [...form.querySelectorAll('.ed-target input[name]')];
    const fields = [...form.querySelectorAll('input, select, textarea')].filter(f => f.name && !targets.includes(f));
    const value = f => f.type === 'checkbox' ? f.checked : f.value;
    const original = new Map(fields.map(f => [f, value(f)]));

    // Keep visual groups and keyboard navigation in the same order.
    for (const grid of form.querySelectorAll('.ed-grid')) {
        const first = grid.querySelector('.ed-item');
        if (!first || Number(first.dataset.element) >= 100) continue;
        const groups = ['Mines et énergie', 'Stockage', 'Installations'].map(label => {
            const section = document.createElement('section');
            section.className = 'ed-grid';
            section.setAttribute('aria-label', label);
            return section;
        });
        for (const item of grid.querySelectorAll('.ed-item')) {
            const id = Number(item.dataset.element);
            const group = [1,2,3,4,12].includes(id) ? 0 : [22,23,24].includes(id) ? 1 : 2;
            groups[group].append(item);
        }
        grid.className = 'ed-buildings';
        grid.append(...groups);
    }
    function refresh() {
        let changes = 0;
        for (const field of fields) {
            const changed = !field.disabled && value(field) !== original.get(field);
            field.classList.toggle('ed-modified', changed);
            if (changed) changes++;
        }
        if (operation) save.name = operation.value;
        save.textContent = 'Enregistrer (' + changes + ' changement' + (changes > 1 ? 's' : '') + ')';
        save.disabled = !changes || targets.some(t => t.value && t.dataset.loaded !== t.value);
    }
    // Pick a player, then one of their planets, by name instead of typing an id.
    const names = JSON.parse(document.getElementById('adm-names')?.textContent || '{}');
    for (const box of form.querySelectorAll('.ed-target')) {
        const name = box.querySelector('.ed-name');
        const place = box.querySelector('.ed-place');
        const id = box.querySelector('input[name]');
        const known = name && names[name.dataset.names];
        if (!known) {
            name?.closest('label').remove();
            place?.closest('label').remove();
            continue;
        }
        const fill = value => {
            id.value = value;
            id.dispatchEvent(new Event('input', {bubbles:true}));
        };
        let request;
        async function places(owner, selected) {
            if (request) request.abort();
            place.replaceChildren(new Option('—', ''));
            place.disabled = true;
            place.dataset.owner = owner;
            if (!owner) return;
            request = new AbortController();
            const url = new URL(location.href);
            url.searchParams.set('planets_of', owner);
            try {
                const rows = await (await fetch(url, {signal: request.signal})).json();
                for (const row of rows) place.append(new Option(row.label, row.id, false, String(row.id) === selected));
                place.disabled = !rows.length;
            } catch (error) {
                if (error.name !== 'AbortError') place.replaceChildren(new Option('Chargement impossible', ''));
            }
        }
        name.addEventListener('input', () => name.setCustomValidity(''));
        name.addEventListener('change', () => {
            if (name.value.trim() && !known[name.value.trim().toLowerCase()]) name.setCustomValidity('Introuvable');
        });
        name.addEventListener('input', () => {
            const owner = String(known[name.value.trim().toLowerCase()] || '');
            if (!owner) return;
            if (!place) {
                if (owner !== id.value) fill(owner);
                return;
            }
            if (owner === place.dataset.owner) return;
            if (id.value) fill('');
            places(owner, '');
        });
        place?.addEventListener('change', () => fill(place.value));
        box.addEventListener('ed-loaded', ({detail}) => {
            if (document.activeElement !== name) name.value = place ? detail.owner_name : detail.name;
            if (place && String(detail.owner) !== place.dataset.owner) places(String(detail.owner), id.value);
        });
    }
    for (const input of targets) {
        const box = input.closest('.ed-target');
        const panel = form.querySelector('[data-for="' + input.name + '"]');
        const title = box.querySelector('strong');
        const detail = box.querySelector('small');
        const image = box.querySelector('img');
        const controls = panel.querySelectorAll('input,select,textarea,button');
        const items = panel.querySelectorAll('.ed-item');
        let timer, request;
        function load() {
            clearTimeout(timer);
            if (request) request.abort();
            input.dataset.loaded = '';
            image.hidden = true;
            detail.textContent = '';
            box.classList.remove('ed-error');
            title.textContent = input.value ? '…' : '—';
            for (const field of controls) {
                field.disabled = true;
                if (field.type === 'checkbox') field.checked = original.get(field);
                else if (original.has(field)) field.value = original.get(field);
            }
            for (const item of items) {
                item.hidden = false;
                item.querySelector('output').textContent = '—';
            }
            refresh();
            if (!input.value) return;
            timer = setTimeout(async () => {
                request = new AbortController();
                const url = new URL(location.href);
                url.searchParams.set('preview', '1');
                url.searchParams.set('target', input.value);
                url.searchParams.set('slot', input.name);
                try {
                    const response = await fetch(url, {signal: request.signal});
                    const data = await response.json();
                    if (!data || data.error) {
                        box.classList.add('ed-error');
                        title.textContent = data?.error || 'ID introuvable';
                        return;
                    }
                    title.textContent = data.name;
                    detail.textContent = data.detail;
                    if (data.image) {
                        image.src = './styles/theme/gow/planeten/' + encodeURIComponent(data.image) + '.jpg';
                        image.hidden = false;
                    }
                    for (const item of items) {
                        const amount = data.values[item.dataset.element];
                        item.hidden = amount === undefined;
                        item.querySelector('output').textContent = amount;
                    }
                    for (const field of controls) field.disabled = !!field.closest('[hidden]');
                    input.dataset.loaded = input.value;
                    refresh();
                    box.dispatchEvent(new CustomEvent('ed-loaded', {detail: data}));
                } catch (error) {
                    if (error.name === 'AbortError') return;
                    box.classList.add('ed-error');
                    title.textContent = 'Chargement impossible';
                }
            }, 250);
        }
        input.addEventListener('input', load);
        load();
    }
    form.addEventListener('click', event => {
        const button = event.target.closest('[data-step]');
        if (!button) return;
        const field = button.parentElement.querySelector('input');
        if (/^\d+$/.test(field.value)) {
            const result = BigInt(field.value) + BigInt(button.dataset.step);
            field.value = result < 0 ? '0' : String(result);
        } else {
            const number = Number(field.value);
            if (!Number.isFinite(number)) return;
            field.value = String(Math.max(0, number + Number(button.dataset.step)));
        }
        field.dispatchEvent(new Event('input', {bubbles:true}));
    });
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    form.addEventListener('reset', () => {
        for (const input of targets) input.defaultValue = input.value;
        setTimeout(refresh, 0);
    });
    refresh();
})();
