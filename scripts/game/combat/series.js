(() => {
    'use strict';
    const $ = selector => document.querySelector(selector);
    const {data, labels: l, names, icons, origin, target, context, flight, dock, real, storage} = JSON.parse($('#sim-data').textContent);
    const form = $('#form'), results = $('#sim-results'), count = $('#sim-count');
    const script = new URL(document.currentScript.src);
    const workerUrl = new URL('series-worker.js' + script.search, script);
    const fmt = new Intl.NumberFormat('fr-FR', {maximumFractionDigits: 1});
    const number = n => fmt.format(n);
    const amount = n => Math.abs(n) >= 1e6 ? number(n / 1e6) + ' M' : number(Math.round(n));
    const signed = n => (n > 0 ? '+' : '') + amount(n);
    const percent = n => number(n * 100) + ' %';
    const escape = value => String(value).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
    // "Ancien simulateur": no series, one fight straight to its report.
    const quick = !count;
    let job, worker, choices, started;

    const dockButton = $('#dock');
    const docked = form.elements.docked;
    if (dockButton) dockButton.onclick = () => {
        for (const field of form.querySelectorAll('[name^="battleinput[0][0]"]')) {
            const id = field.name.match(/\[(\d+)\]$/)[1];
            field.value = dock[id] ?? 0;
        }
        for (const field of form.querySelectorAll('[name^="battlebonus[0][0]"]')) {
            field.disabled = false;
            field.value = dock.bonus[field.name.match(/\[(\d+)\]$/)[1]] ?? 0;
        }
        const cargo = form.elements['battlecargo[0]'];
        if (cargo) cargo.value = dock.cargo ?? 0;
        docked.value = '1';
        window.simForm?.docked();
        techTips();
    };
    for (const loader of document.querySelectorAll('.sim-import form')) {
        loader.onsubmit = () => {
            if (real || loader.elements.replay) return;
            for (const field of form.querySelectorAll('[name^="battle"][name*="][0]["], [name^="battlecargo["]')) {
                const copy = document.createElement('input');
                copy.type = 'hidden';
                copy.name = field.name;
                copy.value = field.value.replace(/\s/g, '');
                loader.append(copy);
            }
            const slots = document.createElement('input');
            slots.type = 'hidden';
            slots.name = 'slots';
            slots.value = form.elements.slots.value;
            loader.append(slots);
        };
    }

    function readForm() {
        const input = {attackers: {}, defenders: {}, target: {...context, planet_type: Number(form.elements.planettype.value)}};
        const resources = [0, 0, 0];
        // Cargo bonus of each attacking fleet; the former page has none and keeps the player's own for the first.
        const cargo = {};
        const tech = {109: 'military_tech', 110: 'defence_tech', 111: 'shield_tech'};
        for (const [key, value] of new FormData(form)) {
            const hold = /^battlecargo\[(\d+)\]$/.exec(key);
            if (hold) {
                const n = Number(value.trim().replace(',', '.') || 0);
                if (!Number.isFinite(n) || n < 0) throw new RangeError();
                cargo[hold[1]] = Math.min(n, data.maxBonus) / 100;
                continue;
            }
            const match = /^battle(input|bonus)\[(\d+)\]\[([01])\]\[(\d+)\]$/.exec(key);
            if (!match) continue;
            const [, kind, slot, side, id] = match;
            const raw = value.trim().replace(/\s/g, '');
            const name = side === '0' ? 'attacker' : 'defender';
            const reported = tech[id] && real?.[name]?.[slot] &&
                form.elements[`battlebonus[${slot}][${side}][${id}]`]?.disabled;
            const fleets = side === '0' ? input.attackers : input.defenders;
            const fleet = fleets[slot] ??= {unit: {}, player: {id: Number(slot) + 1, simulated: true}};
            const bonus = {109:'Attack', 110:'Defensive', 111:'Shield'}[id];
            if (kind === 'bonus') {
                // Bonus in %, on top of the tech level. A replayed report's percentages already hold it.
                const n = Number(raw.replace(',', '.') || 0);
                if (!bonus || !Number.isFinite(n) || n < 0) throw new RangeError();
                if (!reported) (fleet.player.factor ??= {})[bonus] = Math.min(n, data.maxBonus) / 100;
                continue;
            }
            const n = Number(!tech[id] && /^\d{1,3}(\.\d{3})+$/.test(raw) ? raw.replaceAll('.', '') : raw);
            if (!(reported ? Number.isFinite(n) : Number.isSafeInteger(n)) || n < 0) throw new RangeError();
            if (reported) {
                // Report percentages include the base 100% and every combat bonus.
                fleet.player.coords = real.coords[name][slot];
                (fleet.player.factor ??= {})[bonus] = Math.max(0, n - 100) / 100;
            } else if (tech[id]) fleet.player[tech[id]] = n;
            else if (id >= 901 && id <= 903) resources[id - 901] = n;
            else if (n) fleet.unit[id] = n;
        }
        for (const fleets of [input.attackers, input.defenders]) {
            for (const slot of Object.keys(fleets)) {
                if (slot !== '0' && !Object.keys(fleets[slot].unit).length) delete fleets[slot];
            }
        }
        // The fleets as typed: the ones to send and fuel. The fight gets the ships carriers bring.
        const sent = structuredClone(input.attackers);
        for (const fleets of [input.attackers, input.defenders]) {
            // Carriers bring their ships into the fight; containers (shipclass 1001) open and leave it.
            for (const {unit} of Object.values(fleets)) {
                for (const [id, n] of Object.entries({...unit})) {
                    const carrier = data.units[id];
                    if (!carrier?.carries) continue;
                    for (const [carried, k] of Object.entries(carrier.carries)) unit[carried] = (unit[carried] || 0) + k * n;
                    if (carrier.shipclass === 1001) delete unit[id];
                }
            }
        }
        return {input, sent, resources, data, storage: Object.keys(cargo).length ? cargo : storage, count: quick ? 1 : count.valueAsNumber};
    }

    // Hover on a tech: its share, the bonus and the total, as the battle report shows it.
    const steps = {109: 'WEAPONS', 110: 'ARMOUR', 111: 'SHIELDS'};
    function techTips() {
        for (const cell of form.querySelectorAll('.sim-tech-row')) {
            const [level, extra] = cell.querySelectorAll('input');
            const id = level.name.match(/\[(\d+)\]$/)[1];
            const value = Number(String(level.value).replace(',', '.')) || 0;
            if (extra.disabled) {
                cell.title = number(value) + ' % (' + l.included + ')';
                continue;
            }
            const tech = 100 * value * data.constants[steps[id] + '_TECH_INCREMENT_FACTOR'];
            const bonus = Number(String(extra.value).replace(',', '.')) || 0;
            cell.title = `${names[id]} ${number(value)} : +${number(tech)} %\n${l.bonus} : +${number(bonus)} %\n${l.total} : ${number(100 + tech + bonus)} %`;
        }
    }
    form.addEventListener('input', techTips);
    techTips();

    // Deuterium of the player's fleet at full speed, from the server (fleet page rule). Other ACS
    // participants have no known origin or drive levels.
    async function consumption(attackers) {
        if (!flight || Object.keys(attackers).length > 1) return null;
        const body = new URLSearchParams({galaxy: target[0], system: target[1], planet: target[2]});
        for (const [id, n] of Object.entries(attackers[0].unit)) body.append(`ships[${id}]`, n);
        try {
            const answer = await fetch('game.php?page=battleSimulator&mode=fuel&ajax=1', {method: 'POST', body});
            return await answer.json();
        } catch {
            return null;
        }
    }

    function cards(s) {
        const res = a => '<div class="res">' + a.map((v, i) =>
            `<span>${escape(names[901 + i])} <em>${amount(v)}</em></span>`).join('') + '</div>';
        const card = (title, big, body, cls = '') => `<div class="card"><h4 class="${cls}">${title}</h4>
            <div class="big">${big}</div>${body}</div>`;
        const shares = Object.values(s.wins).map(v => v / s.n);
        const colors = ['win', 'draw', 'loss'].map(c => 'background:var(--' + c + ')');
        // The big figure gives the most frequent outcome, so a fight that always ends in a draw reads "100 % nul".
        const top = shares.indexOf(Math.max(...shares));
        const issue = card(l.issue, percent(shares[top]) + ' <small>' + [l.victory, l.drawn, l.defeat][top] + '</small>',
            '<div class="wdl">' + shares.map((v, i) => `<span style="width:${100*v}%;${colors[i]}"></span>`).join('') +
            '</div><div class="legend">' + (shares.filter(v => v > 0).length < 2 ? '' :
                [l.bs_atter, l.draw, l.bs_deffer].map((label, i) => shares[i] > 0 ?
                `<span><i class="dot" style="${colors[i]}"></i>${label} <b>${percent(shares[i])}</b></span>` : '').join('')) +
            `</div><div class="sub">${number(s.rounds)} ${s.rounds === 1 ? l.round : l.rounds}</div>`);
        // The two fights behind the report buttons: red is the side's worst one, green its best one.
        const extremes = (side, best, worst) => {
            const [bad, good] = side === 'attacker' ? [worst, best] : [best, worst];
            if (bad === good) return '';
            const tip = side === 'attacker' ? [l.worstAtt, l.bestAtt] : [l.worstDef, l.bestDef];
            const spans = [[bad, `<span class="sim-worst" title="${tip[0]}">${amount(bad)}</span>`],
                [good, `<span class="sim-best" title="${tip[1]}">${amount(good)}</span>`]];
            // Lower loss on the left, higher on the right, whatever the colour.
            spans.sort((a, b) => a[0] - b[0]);
            return `<div class="sub">${spans[0][1]} · ${spans[1][1]}</div>`;
        };
        const loss = (side, label, cls) => {
            const {low, mean, high, best, worst} = s.stats[side];
            const big = `<span title="${l.range.replace('%1', amount(low)).replace('%2', amount(high))}">${amount(mean)}</span>`;
            return card(label, big, (real ? '<div class="sim-real">'+l.real+' · '+amount(real.loss[side])+'</div>' : '') +
                extremes(side, best, worst) +
                res(s.resources[side]), cls);
        };
        const [m, c] = s.resources.debris;
        const ships = data.recyclers.map(id => number(window.seriesShips(job, id, m+c)) + ' ' + escape(names[id]));
        const debris = card(l.debris, amount(m+c), res([m,c]) +
            `<div class="sub">${ships.join(' · ')}</div>${l.moon} ${percent(s.moon/100)}${s.moonHigh > s.moonLow ? ` (${number(s.moonLow)}–${percent(s.moonHigh/100)})` : ''}`);
        // Metal + crystal + deuterium, like the losses: plunder, minus losses and fuel, plus the debris recycled.
        const sum = a => a.reduce((x, y) => x + y, 0);
        const net = s.loot - sum(s.resources.attacker) - (job.fuel ?? 0);
        const all = net + m + c;
        const fuel = job.fuel === null ? l.unknown : l.fuel + ' ' + amount(job.fuel) + ' D';
        const balance = card(l.balance,
            `<span style="color:var(--${all < 0 ? 'loss' : 'win'})">${signed(all)}</span>`,
            `<div class="sub">${l.loot} ${amount(s.loot)} · ${fuel}</div><div class="res">` +
            [l.none, l.half].map((label, i) => `<span>${label} <em>${signed(net + (m + c)*i/2)}</em></span>`).join('') + '</div>');
        return '<div class="cards">' + issue + loss('attacker', l.attLoss, 'att') +
            loss('defender', l.defLoss, 'def') + debris + balance + '</div>';
    }

    function table(rows, attacking) {
        const side = attacking ? 'attacker' : 'defender';
        const heading = attacking ? l.bs_atter : l.bs_deffer;
        const headers = [l.unit, attacking ? l.sent : l.present, l.min, l.mean, l.max, l.band, l.lost];
        const acs = Object.keys(job.input.attackers).length + Object.keys(job.input.defenders).length > 2;
        const body = rows.filter(r => r.side === side).map(r => {
            const {id, slot, min, max, low, high, mean, sent} = r;
            const pos = n => 100*n/sent + '%';
            const band = (a,b,cls) => `<i class="${cls}" style="left:${pos(a)};width:${pos(b-a)}"></i>`;
            const actual = real?.[side]?.[slot]?.[id];
            const marker = actual == null ? '' : '<b class="sim-real" title="'+l.real+' · '+number(actual)+
                '" style="left:'+pos(Math.min(sent, actual))+'">▼</b>';
            const repair = data.units[id].class === 'Defense' ? `<div class="rep">${number(r.repaired)} ${l.repaired}</div>` : '';
            return `<tr><td>${escape(names[id])}${acs ? '<div class="rep">' + escape(window.simForm?.fleetName(attacking ? 0 : 1, +slot) ?? l.bs_acs_slot + ' ' + (+slot+1)) + '</div>' : ''}</td>
                <td>${number(sent)}</td><td>${number(min)}</td><td>${number(mean)}</td><td>${number(max)}</td>
                <td class="band"><div class="bandw" title="${number(min)} – ${number(max)}">
                ${band(min,max,'r')}${band(low,high,'p')}<i class="m" style="left:${pos(mean)}"></i>${marker}</div></td>
                <td class="lost">${number(sent-mean)}${repair}</td></tr>`;
        }).join('');
        return `<div class="side"><span class="${attacking ? 'att' : 'def'}">${heading}</span></div><table><thead><tr>${headers.map(h => '<th>'+h+'</th>').join('')}</tr></thead>
            <tbody>${body}</tbody></table>`;
    }

    function busy(active) {
        $('#sim-start').disabled = active;
        if (quick) return;
        $('#sim-stop').disabled = !active;
        $('#sim-again').disabled = active;
        $('#sim-edit').disabled = active;
        $('.sim .foot').hidden = active || !choices;
    }
    function fail() {
        worker?.terminate();
        busy(false);
        if (quick) RisistarDialog.alert(l.bs_combat_failed);
        else $('#sim-status').textContent = l.bs_combat_failed;
    }
    async function start() {
        if (quick) {
            // The report tab has to be opened during the click.
            const tab = Dialog.reportInTab() ? window.open('about:blank', '_blank') : null;
            try { job = readForm(); } catch { tab?.close(); return fail(); }
            job.time = new Date().toLocaleString("fr-FR");
            return report(crypto.getRandomValues(new Uint32Array(1))[0], tab);
        }
        if (!count.reportValidity()) return;
        choices = null;
        $('.sim-import').hidden = true;
        form.hidden = true;
        results.hidden = false;
        $('#sim-attack').hidden = true;
        $('#sim-summary').replaceChildren();
        $('#sim-status').textContent = '0 / ' + number(count.valueAsNumber);
        $('.sim .prog i').style.width = '0%';
        busy(true);
        results.scrollIntoView({block: 'start'});
        started = performance.now();
        try {
            job = readForm();
            job.time = new Date().toLocaleString("fr-FR");
            const simulatedFleets = window.simForm.attackChoices(job.sent);
            job.fuel = await consumption(job.sent);
            worker = new Worker(workerUrl);
            worker.onerror = worker.onmessageerror = fail;
            worker.onmessage = ({data: s}) => {
                if (s.failed) return fail();
                try {
                const time = number((performance.now() - started)/1000);
                // Once done, the count alone: "100 combats", not "100 combats sur 100".
                const runs = `${number(s.n)} ${s.n === 1 ? l.run : l.runs.toLowerCase()}`;
                $('#sim-status').textContent = `${s.done ? runs : runs + ' ' + l.of + ' ' + number(job.count)} · ${time} s`;
                $('.sim .prog i').style.width = 100*s.n/job.count + '%';
                $('#sim-summary').innerHTML = cards(s) + table(s.rows, true) + table(s.rows, false);
                if (s.done) {
                    choices = s.choices;
                    if (target[0] > 0 && target[1] > 0 && target[2] > 0 && target[2] <= 15) {
                        const link = $('#sim-attack');
                        link.simulatedFleets = simulatedFleets;
                        link.href = 'game.php?' + new URLSearchParams({page:'fleetTable', galaxy:target[0], system:target[1], planet:target[2], planettype:job.input.target.planet_type, target_mission:1});
                        link.hidden = false;
                    }
                    worker.terminate();
                    busy(false);
                }
                } catch { fail(); }
            };
            worker.postMessage(job);
        } catch { fail(); }
    }
    // One fight of the series (or the single fight of the former page), shown as a battle report.
    function report(seed, tab) {
        busy(true);
        if (!quick) $('#sim-stop').disabled = true;
        const error = () => { tab?.close(); fail(); };
        try {
            worker = new Worker(workerUrl);
            worker.onerror = worker.onmessageerror = error;
            worker.onmessage = ({data: replay}) => {
                worker.terminate();
                if (replay.failed) return error();
                try {
                    const html = window.seriesReport({...replay, job, names, icons, l, escape, number, origin, target});
                    const url = URL.createObjectURL(new Blob([html], {type: 'text/html;charset=utf-8'}));
                    busy(false);
                    if (tab) tab.location.replace(url);
                    else Dialog.CombatReport(url);
                    setTimeout(() => URL.revokeObjectURL(url), 60000);
                } catch { error(); }
            };
            worker.postMessage({...job, seed});
        } catch { error(); }
    }
    $('#sim-start').onclick = start;
    form.onsubmit = e => { if (!form.action.includes("action=moreslots")) { e.preventDefault(); start(); } };
    if (quick) return;
    $('#sim-again').onclick = start;
    $('#sim-stop').onclick = () => { worker.postMessage('stop'); $('#sim-stop').disabled = true; };
    $('#sim-edit').onclick = () => {
        results.hidden = true;
        $('.sim-import').hidden = false;
        form.hidden = false;
        $('.sim-import').scrollIntoView({block: 'start'});
    };
    $('.sim .foot').onclick = e => {
        const choice = e.target.dataset.report;
        if (!choices || !choice) return;
        report(choices[choice], Dialog.reportInTab() ? window.open('about:blank', '_blank') : null);
    };
})();
