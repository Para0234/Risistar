'use strict';
// Hold of one ship $id with the cargo bonus of the player's own fleet (the first attacker).
const shipHold = ({data, storage}, id) =>
    data.units[id].capacity * (1 + ((typeof storage === 'object' ? storage[0] : storage) ?? 0));
window.seriesShips = (job, id, total) => Math.ceil(total / shipHold(job, id));
// Ships $id that take all the plunderable $stocks: the split can leave a hold of that exact size partly empty.
window.lootShips = function (job, id, stocks) {
    const hold = shipHold(job, id), total = stocks.reduce((a, b) => a + b, 0);
    const enough = n => splitLoot(stocks, n * hold).reduce((a, b) => a + b, 0) > total - 1;
    // Three times the stocks always fill up: a third for metal, then at least a third for each other one.
    let low = Math.ceil(total / hold) - 1, high = Math.ceil(3 * total / hold);
    while (high - low > 1) {
        const middle = Math.floor((low + high) / 2);
        if (enough(middle)) high = middle; else low = middle;
    }
    return high;
};

// Standalone document for the game's Fancybox iframe or the player's report tab.
window.seriesReport = function ({result, loot, job, names, icons, l, escape, number}) {
    const {input, data} = job;
    const sum = values => values.reduce((a,b) => a+b, 0);
    const count = n => number(Math.round(n));
    const columns = [];
    for (const side of ['attackers', 'defenders']) {
        for (const [slot, fleet] of Object.entries(input[side])) {
            columns.push({side, slot, player: fleet.player, cls: side === 'attackers' ? 'att' : 'def'});
        }
    }
    const col = (position, text = '') => `<th class="combat-label-col is-${position}">${text}</th>`;
    const group = (cls, side, title) =>
        `<th class="is-${cls}" colspan="${Object.keys(input[side]).length}">${title}</th>`;
    function playerCell({slot, player, cls, units}) {
        const attacking = cls === 'att';
        const techs = [player.military_tech, player.defence_tech, player.shield_tech];
        const steps = ['WEAPONS', 'ARMOUR', 'SHIELDS'];
        const tech = techs.map((v, i) => {
            const id = 109+i;
            const value = 100*(1 + (v ?? 0)*data.constants[steps[i] + '_TECH_INCREMENT_FACTOR'] + (player.factor?.[['Attack','Defensive','Shield'][i]] ?? 0));
            return `<span class="combat-tech"><img class="combat-tech-icon" src="${Skin}gebaeude/${id}.gif" alt="${escape(names[id])}">
                    <span class="combat-tech-value">${count(value)}%</span></span>`;
        }).join('');
        const destroyed = !Object.values(units).some(Boolean);
        return `<th class="is-${cls}"><div class="combat-player combat-player--${attacking ? 'attacker' : 'defender'}${destroyed ? ' is-destroyed' : ''}">
            <div class="combat-player-name">${attacking ? l.bs_atter : l.bs_deffer} Nr.${+slot+1}</div>
            <div class="combat-player-tech">${tech}</div>
            ${destroyed ? '<div class="combat-destroyed">'+l.sys_destroyed+'</div>' : ''}</div></th>`;
    }
    function round(snapshot, i) {
        const last = i === result.rounds;
        // The adapter publishes the rebuilt defences in the last snapshot.
        const state = last ? {attackers: result.attacker.survivors, defenders: result.defender.survivors} : snapshot;
        const players = columns.map(c => ({...c, units: state[c.side][c.slot]}));
        const ids = Object.keys(names).filter(id => players.some(p => p.units[id]));
        const rows = ids.map(id => {
            const label = `<span class="combat-ship"><span class="spy-class-icon combat-ship-icon spy-ci-${icons[id]}"></span>
                <span class="combat-ship-label">${escape(names[id])}</span></span>`;
            const cells = players.map(({units,cls}) => units[id] ?
                `<td class="is-${cls}">${count(units[id])}</td>` : `<td class="is-${cls} is-empty">–</td>`).join('');
            return '<tr>'+col('start', label)+cells+col('end', label)+'</tr>';
        }).join('');
        const size = players.length === 2 ? 'is-duel' : players.length > 4 ? 'is-crowded' : '';
        return `<details class="combat-round" ${!i || last ? 'open' : ''}>
            <summary class="combat-round-title"><span class="combat-round-label">${last && i ? l.sys_attack_after : l.sys_attack_round+' '+(i+1)}</span></summary>
            <div class="combat-round-body"><div class="combat-compare-scroll"><table class="combat-compare ${size}">
            <colgroup><col class="combat-col-label is-start">${players.map(p => '<col class="combat-col-'+p.cls+'">').join('')}<col class="combat-col-label is-end"></colgroup>
            <thead><tr>${col('start')}${group('att','attackers',l.bs_atter)}${group('def','defenders',l.bs_deffer)}${col('end')}</tr>
            <tr>${col('start',l.sys_ship_type)}${players.map(playerCell).join('')}${col('end',l.sys_ship_type)}</tr></thead>
            <tbody>${rows}</tbody></table></div></div></details>`;
    }
    const resources = a => a.map((v,i) => count(v) + ' ' + escape(names[901+i])).join(', ');
    const plunderable = job.resources.map(v => v * data.loot);
    const transport = (label, ids, ships) => '<div>' + label.replace('%s',
        ids.map(id => count(ships(id)) + ' ' + escape(names[id])).join(' ' + l.or + ' ')) + '</div>';
    const win = result.winner === 'attacker', lose = result.winner === 'defender';
    const styles = [...document.querySelectorAll('link[rel=stylesheet]')].map(link =>
        '<link rel="stylesheet" href="'+link.href+'">').join('');
    return `<!doctype html><html lang="fr"><head><meta charset="utf-8"><base href="${new URL('.', location.href)}">
        <meta name="viewport" content="width=device-width,initial-scale=1"><title>${l.bs_atter} VS ${l.bs_deffer}</title>${styles}</head>
        <body id="raport" class="popup"><main id="content"><div class="combat-report">
        <p class="combat-report-intro"><span class="combat-report-intro-title">${l.sys_attack_title}</span> ${job.time}</p>
        ${result.history.map(round).join('')}
        <section class="combat-result">
        <p class="combat-result-winner ${win ? 'is-win' : lose ? 'is-lose' : ''}">${win ? l.sys_attacker_won : lose ? l.sys_defender_won : l.sys_both_won}</p>
        ${win ? '<p class="combat-result-line">'+l.sys_stealed_ressources+' '+resources(loot)+'</p>' : ''}
        <p class="combat-result-line">${l.sys_attacker_lostunits} ${count(sum(result.attacker.losses))} ${l.sys_units}</p>
        <p class="combat-result-line">${l.sys_defender_lostunits} ${count(sum(result.defender.losses))} ${l.sys_units}</p>
        <p class="combat-result-line">${l.debree_field_1} ${resources(result.debris)}${l.debree_field_2}</p>
        <p class="combat-result-line">${l.sys_moonproba} ${result.moonChance} %</p>
        <div class="combat-result-extra">${sum(result.debris) ? transport(l.debrisShips, data.recyclers, id => window.seriesShips(job, id, sum(result.debris))) : ''}
        ${sum(plunderable) ? transport(l.lootShips, data.cargoShips, id => window.lootShips(job, id, plunderable)) : ''}</div></section>
        <div class="combat-report-close-wrap"><button class="combat-report-close" onclick="parent===window?window.close():parent.$.fancybox.close()">${l.sys_raport_close}</button></div>
        </div></main><script>
        document.addEventListener('click', e => {
            const row = e.target.closest('tbody tr');
            if (!row) return;
            const selected = document.querySelector('tr.is-selected');
            selected?.classList.remove('is-selected');
            if (selected !== row) row.classList.add('is-selected');
        });
        </script></body></html>`;
};
