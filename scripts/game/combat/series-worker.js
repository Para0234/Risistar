'use strict';
importScripts('engine.js' + location.search);

// Metal equivalent with the weights of the server.
const equivalent = (data, amounts) => amounts.reduce((sum, v, i) => sum + v * data.value[i], 0);
const sides = ['attacker', 'defender'];

// calculateSteal() for fleets that start empty, with the loot share of the server. Cargo bonus by attacking
// fleet; the former page gives one number, for the first attacker only (the player's own fleet).
function plunder(result, {resources, data, storage = 0}) {
    if (result.winner !== 'attacker') return [0, 0, 0];
    let room = 0;
    for (const [slot, fleet] of Object.entries(result.attacker.survivors)) {
        let space = 0;
        for (const [id, n] of Object.entries(fleet)) space += data.units[id].capacity * n;
        room += space * (1 + (typeof storage === 'object' ? storage[slot] ?? 0 : slot === '0' ? storage : 0));
    }
    const [m, c, d] = resources.map(v => v * data.loot);
    const metal = Math.min(room / 3, m);
    room -= metal;
    const crystal = Math.min(room / 2, c);
    room -= crystal;
    const deut = Math.min(room, d);
    room -= deut;
    const extra = Math.min(room / 2, m - metal);
    return [metal + extra, crystal + Math.min(room - extra, c - crystal), deut];
}

function distribution(values, n) {
    const sorted = values.slice(0, n).sort();
    const at = p => sorted[Math.round(p * (n - 1))];
    return {min: sorted[0], low: at(.05), mean: sorted.reduce((a, b) => a + b, 0) / n,
        high: at(.95), max: sorted[n - 1]};
}

function series(job) {
    const {input, data, count} = job;
    const seeds = crypto.getRandomValues(new Uint32Array(count));
    const wins = {attacker: 0, draw: 0, defender: 0};
    const totals = {attacker: [0, 0, 0], defender: [0, 0, 0], debris: [0, 0]};
    // losses: metal equivalent, to pick the fights to show. units: metal + crystal + deuterium, as battle reports count.
    const losses = {}, units = {}, rows = [];
    for (const side of sides) {
        losses[side] = new Float64Array(count);
        units[side] = new Float64Array(count);
        for (const [slot, fleet] of Object.entries(input[side + 's'])) {
            for (const [id, sent] of Object.entries(fleet.unit)) {
                rows.push({side, slot, id, sent, repaired: 0, values: new Float64Array(count)});
            }
        }
    }
    let n = 0, rounds = 0, moon = 0, moonLow = Infinity, moonHigh = -Infinity, loot = 0;
    let best = -Infinity, worst = Infinity, bestSeed, worstSeed, bestAt, worstAt;
    function run() {
        const r = RisistarCombat.simulate(input, data, seeds[n]);
        wins[r.winner]++;
        rounds += r.rounds;
        moon += r.moonChance;
        moonLow = Math.min(moonLow, r.moonChance);
        moonHigh = Math.max(moonHigh, r.moonChance);
        const gain = equivalent(data, plunder(r, job));
        loot += gain;
        for (const side of sides) {
            losses[side][n] = equivalent(data, r[side].losses);
            units[side][n] = r[side].losses.reduce((a, b) => a + b, 0);
            r[side].losses.forEach((v, i) => totals[side][i] += v);
        }
        r.debris.forEach((v, i) => totals.debris[i] += v);
        for (const row of rows) {
            row.values[n] = r[row.side].survivors[row.slot][row.id];
            row.repaired += r[row.side].repaired[row.slot][row.id];
        }
        // Net advantage before recycling. Fuel is constant across the series.
        const score = gain + losses.defender[n] - losses.attacker[n];
        if (score > best) { best = score; bestSeed = seeds[n]; bestAt = n; }
        if (score < worst) { worst = score; worstSeed = seeds[n]; worstAt = n; }
        n++;
    }
    function publish(done) {
        const resources = {}, stats = {};
        for (const key of Object.keys(totals)) resources[key] = totals[key].map(v => v / n);
        for (const side of sides) {
            // Losses of the fights the report buttons open: most and least favourable to the attacker.
            stats[side] = {...distribution(units[side], n), best: units[side][bestAt], worst: units[side][worstAt]};
        }
        const mean = side => losses[side].slice(0, n).reduce((a, b) => a + b, 0) / n;
        const [attacker, defender] = sides.map(mean);
        let distance = Infinity, typical;
        for (let i = 0; i < n; i++) {
            const delta = (losses.attacker[i] - attacker) ** 2 + (losses.defender[i] - defender) ** 2;
            if (delta < distance) { distance = delta; typical = seeds[i]; }
        }
        postMessage({n, done, wins, rounds: rounds / n, moon: moon / n, moonLow, moonHigh,
            loot: loot / n, resources, stats, choices: {typical, best: bestSeed, worst: worstSeed},
            rows: rows.map(({values, repaired, ...row}) =>
                ({...row, repaired: repaired / n, ...distribution(values, n)}))});
    }
    let stopped = false, next = performance.now() + 200;
    self.onmessage = () => { stopped = true; };
    function batch() {
        try {
            const until = performance.now() + 40;
            while (!stopped && n < count) {
                run();
                if (performance.now() >= until) break;
            }
            if (stopped || n === count) return publish(true);
            if (performance.now() >= next) {
                publish(false);
                next = performance.now() + 350;
            }
            setTimeout(batch, 0);
        } catch {
            postMessage({failed: true});
        }
    }
    batch();
}

self.onmessage = ({data: job}) => {
    try {
        if (job.seed === undefined) return series(job);
        const result = RisistarCombat.simulate(job.input, job.data, job.seed);
        postMessage({result, loot: plunder(result, job)});
    } catch {
        postMessage({failed: true});
    }
};
