'use strict';
const {createInterface} = require('node:readline');
const {simulate} = require('../../scripts/game/combat/engine.js');

function fleets(side, first, players) {
    return side.map(([id, [military_tech, shield_tech, defence_tech], unit, opts], i) =>
        [first + i, {unit, player: {id, military_tech, shield_tech, defence_tech, simulated: true,
            ...(opts ?? players?.[id])}}]);
}

function replay(job, data, n) {
    const attackers = fleets(job.A, 1, job.players), defenders = fleets(job.D, 0, job.players);
    const input = {attackers, defenders, target: job.target};
    const flatten = (a, d) => [attackers, defenders].flatMap((side, i) =>
        side.flatMap(([k, f]) => f.unit.map(([id]) => (i ? d : a)[k][id])));
    const wins = {attacker: 'a', defender: 'r', draw: 'w'};
    return Array.from({length: n}, (_, i) => {
        const r = simulate(input, data, (job.seed ?? job.seed0 ?? 1) + i);
        const h = r.history.at(-1), a = r.attacker, d = r.defender;
        return [flatten(h.attackers, h.defenders), flatten(a.survivors, d.survivors),
            wins[r.winner], a.debris, d.debris, r.rounds, r.moonChance,
            [a,d].map(s => s.losses.reduce((x,y) => x+y))];
    });
}

const sum = a => a.reduce((x,y) => x+y, 0);
function compare(job, data, php) {
    const n = php.length, js = replay(job, data, n);
    const same = php.filter((r,i) => JSON.stringify(r) === JSON.stringify(js[i])).length;
    const metrics = {};
    let gap = 0, raw = -1, worst;
    function measure(name, read, scale = 1) {
        const [p,j] = [php,js].map(rows => rows.map(read));
        const x = sum(p)/n, y = sum(j)/n;
        const variance = (v,m) => sum(v.map(t => (t-m)**2))/(n-1);
        const se = Math.sqrt((variance(p,x)+variance(j,y))/n)*scale;
        const delta = Math.abs(x-y)*scale, excess = Math.max(0,delta-2*se);
        if (!Number.isFinite(excess)) throw Error(job.tag+' '+name);
        metrics[name] = {php:x, js:y, se, gap:excess};
        if (excess > gap || (excess === gap && delta > raw)) {
            gap = excess;
            raw = delta;
            worst = name;
        }
    }
    let index = 0;
    for (const [s,side] of ['A','D'].entries()) {
        const stacks = [], cap = [0,0];
        for (const [i, [,,units]] of job[side].entries()) {
            for (const [id,count] of units) {
                const k = index++, u = data.units[id], [m,c,d] = u.cost;
                const label = side+'/'+(i+1-s)+'/'+id;
                stacks.push({k,count,value:m+2*c+4*d});
                measure(label+'/alive', r => r[0][k], 100/count);
                measure(label+'/final', r => r[1][k], 100/count);
                if (u.class === 'Defense' || job.players || job[side][i][3])
                    measure(label+'/repaired', r => r[1][k]-r[0][k], 100/count);
                const rate = data.debris[u.class];
                if (!u.nodebris) for (let t=0;t<2;t++) cap[t] += count*u.cost[t]*rate;
            }
        }
        const total = sum(stacks.map(t => t.count*t.value));
        for (const stage of [0,1]) {
            measure(side+(stage ? '/netLossPct' : '/lossPct'), r =>
                100*sum(stacks.map(t => (t.count-r[stage][t.k])*t.value))/Math.max(total,1));
        }
        for (const t of [0,1]) measure(side+(t ? '/crystal' : '/metal'),
            r => r[3+s][t], 100/Math.max(1,cap[t]));
    }
    measure('moon', r => r[6]);
    for (const [name,w] of Object.entries({win:'a',draw:'w',loss:'r'}))
        measure(name, r => r[2]===w ? 100 : 0);
    return {family: job.family, tag: job.tag, n, same, gap, raw, worst, metrics};
}

function verdict(cases) {
    cases.sort((a,b) => b.gap-a.gap || b.raw-a.raw);
    const fights = sum(cases.map(c => c.n)), identical = sum(cases.map(c => c.same));
    const q = p => cases[cases.length-Math.ceil(p*cases.length)].gap;
    return {cases:cases.length, fights, identical, identicalPct:100*identical/fights,
        p50:q(.5), p90:q(.9), p99:q(.99), p999:q(.999), max:q(1),
        above:[1,2,3].map(k => cases.filter(c => c.gap>k).length), worst:cases.slice(0,10)};
}

async function main() {
    let data;
    const cases = [];
    for await (const line of createInterface({input:process.stdin})) {
        const entry = JSON.parse(line);
        if (!Array.isArray(entry)) {
            data = entry;
            continue;
        }
        const [job,rows] = entry;
        const {metrics,...summary} = compare(job,data,rows);
        console.log(JSON.stringify({...summary,metrics}));
        cases.push(summary);
    }
    if (!cases.length) throw Error('Empty input');
    const result = verdict(cases);
    console.log(JSON.stringify({verdict:result}));
    if (result.max>2) process.exitCode = 1;
}
if (require.main === module) main().catch(e => { console.error(e); process.exitCode=2; });
module.exports = {verdict};
