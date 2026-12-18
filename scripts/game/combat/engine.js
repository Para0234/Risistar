/*
 * RONCH, the Risistar S20 combat engine, is a modified version of OPBE by Jstar (AGPL v3).
 * Risistar ported the S20 histogram model to JavaScript (2026-12-17).
 * Copyright (C) 2013-2015 Jstar and contributors.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * importScripts('engine.js') or require('./engine.js').
 * simulate({attackers, defenders, target?}, CombatEngine::simulatorData(), seed)
 * Fleet and unit dictionaries may also be Maps or [key, value] pairs to retain
 * PHP insertion order. Each fleet has {player, unit} as in calculateAttack.
 * Supply player.npc_class_pirate explicitly for account-backed pirates.
 * As on the server, simulated players and id 0 never get that repair.
 * target defaults to a planet without a moon. For a lair pass lair_tier: it never
 * makes a moon. Results use [metal, crystal, deuterium]
 * for losses and [metal, crystal] for debris. Round zero is the initial state.
 */
(function (root) {
    'use strict';
    const ENGINE_VERSION = 's20.2';
    const {floor, ceil, min, max, sqrt, log, log1p, exp, pow, cos, PI} = Math;
    // PHP round() at precision zero rounds negative halves away from zero.
    const round = x => Math.sign(x) * Math.round(Math.abs(x));
    const entries = obj => obj instanceof Map || Array.isArray(obj) && Array.isArray(obj[0])
        ? obj : Object.entries(obj);
    const total = side => side.reduce((n, st) => n + st.n, 0);

    // MT19937. PHP draws 31 bits for mt_rand(), but uses all 32 for integer ranges.
    class Random {
        constructor(seed) {
            this.words = new Uint32Array(624);
            this.words[0] = seed;
            for (let i = 1; i < 624; i++) {
                const x = this.words[i - 1];
                this.words[i] = Math.imul(1812433253, x ^ (x >>> 30)) + i;
            }
            this.index = 624;
        }
        word() {
            const a = this.words;
            if (this.index === 624) {
                for (let i = 0; i < 624; i++) {
                    const x = (a[i] & 0x80000000) | (a[(i + 1) % 624] & 0x7fffffff);
                    a[i] = a[(i + 397) % 624] ^ (x >>> 1) ^ ((x & 1) ? 0x9908b0df : 0);
                }
                this.index = 0;
            }
            let x = a[this.index++];
            x ^= x >>> 11;
            x ^= (x << 7) & 0x9d2c5680;
            x ^= (x << 15) & 0xefc60000;
            return (x ^ (x >>> 18)) >>> 0;
        }
        draw() { return this.word() >>> 1; }
        indexBelow(n) {
            const limit = 4294967296 - 4294967296 % n;
            let x;
            do { x = this.word(); } while (x >= limit);
            return x % n;
        }
        gaussian() {
            let x;
            do { x = this.draw() / RAND_MAX; } while (!x);
            return sqrt(-2 * log(x)) * cos(2 * PI * (this.draw() / RAND_MAX));
        }
    }
    const RAND_MAX = 2147483647;
    const places = Object.create(null);
    function sortPairs(x, y) {
        const order = x.map((_, i) => i).sort((a, b) => x[a] - x[b] || y[a] - y[b]);
        return [order.map(i => x[i]), order.map(i => y[i])];
    }
    function firstAbove(values, x, inclusive) {
        let lo = 0, hi = values.length;
        while (lo < hi) {
            const mid = (lo + hi) >>> 1;
            if (values[mid] > x || (inclusive && values[mid] === x)) hi = mid;
            else lo = mid + 1;
        }
        return lo;
    }

    // Sparse hull bins retain their deposit order, including for later random draws.
    function newMass() {
        const mass = [];
        mass.order = [];
        return mass;
    }
    function* bins(mass) {
        for (const k of mass.order) yield [k, mass[k]];
    }

    function makeEngine(constants) {
        const {
            SHIELD_CELLS, ROUNDS, SHIELDS_TECH_INCREMENT_FACTOR, ARMOUR_TECH_INCREMENT_FACTOR,
            WEAPONS_TECH_INCREMENT_FACTOR, MIN_PROB_TO_EXPLODE, DEFENSE_REPAIR_PROB,
            SHIP_REPAIR_PROB, USE_RF, HIST_BINS, HIST_HEAVY, HIST_LAMBDA_EXACT, HIST_EXTRA_ROLLS, HIST_RANDOM,
            HIST_SMALL_STACK, HIST_DRIZZLE, HIST_BOLT_SPLIT, HIST_BOLT_GAPS, HIST_EXACT_UNITS,
            HIST_EXACT_HITS, HIST_STACK_HITS, HIST_QUAD, HIST_PMAX, HIST_JTRIM, HIST_WALKS, HIST_WALK_MIN,
            HIST_NO_BOUNCE, REPAIRED_DO_DEBRIS
        } = constants;

        // PlayerGroup / Fleet / ShipType. The first fleet supplies a player's techs.
        function group(fleets, units) {
            const players = new Map(), template = [];
            for (const [fid, fleet] of entries(fleets)) {
                const p = fleet.player, key = String(p.id);
                const initial = {};
                template.push([fid, initial]);
                if (!players.has(key)) {
                    const factor = (tech, bonus, step) => {
                        const level = Number(p[tech] ?? 0) + Number(p.factor?.[bonus] ?? 0) / step;
                        if (!Number.isFinite(level) || level < -1e-9) throw new RangeError(tech);
                        return level > 1e-9 ? 1 + step * level : 1;
                    };
                    players.set(key, {
                        attack: factor('military_tech', 'Attack', WEAPONS_TECH_INCREMENT_FACTOR),
                        shield: factor('shield_tech', 'Shield', SHIELDS_TECH_INCREMENT_FACTOR),
                        armour: factor('defence_tech', 'Defensive', ARMOUR_TECH_INCREMENT_FACTOR),
                        pirate: p.id > 0 && !Number(p.simulated) && Number(p.npc_class_pirate) === 1,
                        stacks: []
                    });
                }
                const player = players.get(key);
                for (const [id, count] of entries(fleet.unit)) {
                    const n = Number(count), unit = units[id];
                    if (n === 0) {
                        initial[id] = 0;
                        continue;
                    }
                    if (!unit || !Number.isSafeInteger(n) || n < 0) throw new RangeError('Invalid stack ' + id);
                    player.stacks.push({
                        id: Number(id), fid, unit, pirate: player.pirate, n, start: n,
                        power: unit.attack * player.attack, S: unit.shield * player.shield,
                        H: max(1e-9, unit.hull * player.armour), hist: null, hull: null,
                        hits: null, indexed: false, accN: null, accP: null, accQ: null
                    });
                }
            }
            const side = Array.from(players.values()).flatMap(p => p.stacks);
            side.template = template;
            return side;
        }

        // Fire / FireManager. The extra shots follow a negative binomial distribution.
        function rapidFire(n, p, rng) {
            if (!(p > 0 && p < 1)) return 0;
            let k = 0;
            if (n <= HIST_SMALL_STACK) {
                const lp = log(p);
                for (let i = 0; i < n; i++) k += floor(log((rng.draw() + 1) / (RAND_MAX + 2)) / lp);
                return k;
            }
            const mean = n * p / (1 - p);
            if (mean >= 25) return max(0, round(mean + rng.gaussian() * sqrt(n * p) / (1 - p)));
            const u = rng.draw() / (RAND_MAX + 1);
            let pk = exp(n * log1p(-p)), cum = pk;
            while (u > cum && pk > 0) {
                pk *= (k + n) / (k + 1) * p;
                k++;
                cum += pk;
            }
            return k;
        }

        function shotTable(shooters, targets, rng) {
            const pool = total(targets), merged = new Map();
            for (const t of targets) merged.set(t.id, (merged.get(t.id) ?? 0) + t.n);
            const shots = shooters.map(st => {
                let p = 0;
                if (USE_RF) for (const [id, count] of merged) {
                    const rf = st.unit.rf[id];
                    if (rf > 1) p += (1 - 1 / rf) * (count / pool);
                }
                return st.n + rapidFire(st.n, p, rng);
            });
            const [pw, rem] = sortPairs(shooters.map(st => st.power), shots);
            const c0 = [0], c1 = [0], c2 = [0];
            pw.forEach((v, i) => {
                c0.push(c0[i] + rem[i]);
                c1.push(c1[i] + rem[i] * v);
                c2.push(c2[i] + rem[i] * v * v);
            });
            return {pw, c0, c1, c2, pool, draw: {rem, pool}};
        }

        // Geometric skips sample all exact stacks without assigning the same shot twice.
        function drawHits({draw, pw}, n, rng) {
            const pr = n / draw.pool, rem = draw.rem, hits = [];
            draw.pool -= n;
            if (pr >= 1) {
                rem.forEach((r, i) => { if (r > 0) hits.push([pw[i], r]); });
                rem.fill(0);
                return hits;
            }
            const lq = log1p(-pr), got = new Map();
            let base = 0, pos = -1, i = 0;
            for (;;) {
                pos += floor(log((rng.draw() + 1) / (RAND_MAX + 2)) / lq) + 1;
                while (i < rem.length && pos >= base + rem[i]) base += rem[i++];
                if (i === rem.length) break;
                got.set(i, (got.get(i) ?? 0) + 1);
            }
            for (const [j, count] of got) {
                rem[j] -= count;
                hits.push([pw[j], count]);
            }
            return hits;
        }

        // ShipType::exactSides. Only publish hits when both sides fit the shot budget.
        function exactSides(sides, rng) {
            const hits = new Map();
            for (const side of sides) for (const st of side) hits.set(st, []);
            for (let x = 0; x < 2; x++) {
                const targets = sides[1 - x];
                let pool = 0, shots = 0;
                const cum = targets.map(t => pool += t.n);
                for (const st of sides[x]) {
                    for (let i = 0; i < st.n; i++) {
                        let rf;
                        do {
                            if (++shots > HIST_EXACT_HITS) return false;
                            const u = rng.indexBelow(pool);
                            const k = firstAbove(cum, u, false), t = targets[k];
                            if (st.power > 0) hits.get(t).push([u - (cum[k - 1] ?? 0), st.power]);
                            rf = USE_RF ? st.unit.rf[t.id] : 0;
                        } while (rf > 1 && rng.draw() / (RAND_MAX + 1) >= 1 / rf);
                    }
                }
            }
            for (const [st, seq] of hits) {
                st.hits = seq;
                st.indexed = true;
            }
            return true;
        }

        const bounceLimit = S => HIST_NO_BOUNCE ? 0 : S / SHIELD_CELLS;
        function exactRound(st, rng) {
            const {n, H, S, hist} = st;
            const hull = st.hull ?? Array(n).fill(1);
            if (!st.hull && hist) {
                // per level, in order: running share, mean, spread (null if none) and the spread levels so far, each
                // of which draws a sign when a ship walks past it
                const cum = [], mu = [], sd = [], nv = [];
                let acc = 0, v = 0;
                for (const b of hist[0].order) {
                    acc += hist[0][b];
                    cum.push(acc);
                    mu.push(hist[1][b]);
                    if (hist[2][b] > 0) {
                        v++;
                        sd.push(sqrt(hist[2][b]));
                    } else sd.push(null);
                    nv.push(v);
                }
                const nb = cum.length;
                for (let i = 0; i < n; i++) {
                    const u = rng.draw() / (RAND_MAX + 1);
                    let x = 1;
                    if (nb > 0) {
                        // the first level whose running share passes u, else the last
                        let lo = 0, hi = nb - 1;
                        while (lo < hi) {
                            const mid = (lo + hi) >>> 1;
                            if (u < cum[mid]) hi = mid;
                            else lo = mid + 1;
                        }
                        // the signs drawn on the way
                        for (let k = nv[lo] - (sd[lo] !== null ? 1 : 0); k > 0; k--) rng.draw();
                        x = mu[lo];
                        if (sd[lo] !== null) x += ((rng.draw() & 1) ? 1 : -1) * sd[lo];
                    }
                    hull[i] = min(1, max(1e-9, x));
                }
            }
            const seq = st.indexed ? st.hits : [];
            if (!st.indexed) for (const [power, count] of st.hits)
                for (let i = 0; i < count; i++) seq.push(power);
            const shields = Array(n).fill(S / H), bounce = bounceLimit(S) / H;
            const threshold = 1 - MIN_PROB_TO_EXPLODE - 1e-9;
            for (let t = 0; t < seq.length && st.n; t++) {
                const r = t + rng.indexBelow(seq.length - t), e = seq[r];
                seq[r] = seq[t];
                const i = st.indexed ? e[0] : n > 1 ? rng.indexBelow(n) : 0;
                const d = (st.indexed ? e[1] : e) / H;
                if (hull[i] <= 0 || d <= bounce) continue;
                if (d <= shields[i]) shields[i] -= d;
                else {
                    hull[i] -= d - shields[i];
                    shields[i] = 0;
                }
                if (hull[i] <= 1e-12 || (hull[i] < threshold && rng.draw() / RAND_MAX > hull[i])) {
                    hull[i] = 0;
                    st.n--;
                }
            }
            st.hits = null;
            st.hist = null;
            st.hull = hull.filter(x => x > 0);
            const mass = newMass(), a1 = [], a2 = [];
            for (const x of st.hull) {
                const k = min(HIST_BINS, floor(x * HIST_BINS));
                if (mass[k] === undefined) mass.order.push(k);
                mass[k] = (mass[k] ?? 0) + 1 / st.n;
                a1[k] = (a1[k] ?? 0) + x / st.n;
                a2[k] = (a2[k] ?? 0) + x * x / st.n;
            }
            if (st.n && (mass.order.length !== 1 || !mass[HIST_BINS])) st.hist = histState(mass, a1, a2);
        }

        // ShipType::receiveShots. Split bolts where the two classes best preserve
        // shot power. Prefix sums give the first two moments without walking each hit.
        function boltSplit({pw, c0, c1, c2}, z, h, o, S, H) {
            const n = pw.length;
            if (S <= 0 || n - z < 2) return h;
            const cuts = new Set([h]), k = firstAbove(pw, S, false);
            if (k > z && k < n) cuts.add(k);
            const cap = S + H;
            if (HIST_BOLT_GAPS && (h <= z || h >= n))
                for (let i = z + 1; i < n; i++)
                    if (pw[i] > pw[i - 1] && pw[i - 1] < cap) cuts.add(i);
            if (cuts.size < 2) return h;
            const spread = [];
            let best = h;
            for (const cut of cuts) {
                let sse = 0;
                for (const [i, j] of [[z, cut], [cut, n]]) {
                    const count = c0[j] - c0[i];
                    if (count <= 0) continue;
                    const m = min(j, max(i, o)), over = c0[j] - c0[m];
                    const P = c1[m] - c1[i] + over * cap;
                    const Q = c2[m] - c2[i] + over * cap * cap;
                    sse += max(0, Q - P * P / count);
                }
                spread[cut] = sse;
                if (sse < HIST_BOLT_SPLIT * spread[h] && sse < spread[best]) best = cut;
            }
            return best;
        }

        function receiveShots(st, table, rng) {
            const {pw, c0, c1, c2, pool} = table;
            const {S, H, n} = st, share = n / pool, end = pw.length;
            st.indexed = false;
            if (HIST_STACK_HITS > 0 && n <= HIST_SMALL_STACK && share * c0[end] <= HIST_STACK_HITS) {
                st.hits = drawHits(table, n, rng);
                return;
            }
            const a = firstAbove(pw, max(0, bounceLimit(S)), false);
            let h = max(a, firstAbove(pw, S + HIST_HEAVY * H, true));
            const z = min(h, max(a, firstAbove(pw, HIST_DRIZZLE * H, true)));
            const o = max(h, firstAbove(pw, S + H, false));
            if (HIST_BOLT_SPLIT > 0) h = boltSplit(table, z, h, o, S, H);
            st.accN = [0, 0, 0];
            st.accP = [0, 0, 0];
            st.accQ = [0, 0, 0];
            const edges = [a, z, h, end];
            for (let c = 0; c < 3; c++) {
                const i = edges[c], j = edges[c + 1], m = c === 2 ? o : j;
                if (j <= i) continue;
                const over = c0[j] - c0[m], cap = S + H;
                st.accN[c] = share * (c0[j] - c0[i]);
                st.accP[c] = share * (max(0, c1[m] - c1[i]) + over * cap);
                st.accQ[c] = share * (max(0, c2[m] - c2[i]) + over * cap * cap);
            }
        }

        function binomial(n, p, rng) {
            if (p <= 0) return 0;
            if (p >= 1) return n;
            if (!HIST_RANDOM) return round(n * p);
            let k = 0;
            if (n <= HIST_SMALL_STACK) {
                for (let i = 0; i < n; i++) if (rng.draw() / RAND_MAX < p) k++;
                return k;
            }
            const pp = min(p, 1 - p);
            if (n * pp < 25) {
                const u = rng.draw() / (RAND_MAX + 1);
                let pk = exp(n * log1p(-pp)), cum = pk;
                while (u > cum && k < n && pk > 0) {
                    pk *= (n - k) / (k + 1) * pp / (1 - pp);
                    k++;
                    cum += pk;
                }
                return pp === p ? k : n - k;
            }
            return min(n, max(0, round(n * p + rng.gaussian() * sqrt(n * p * (1 - p)))));
        }

        // Hull distributions use fractions of full hull. Each occupied bin carries
        // its mass, mean and variance. Try the joint walk before sequential volleys.
        function resolve(st, pool, rng) {
            if (st.hits !== null) return exactRound(st, rng);
            const {n, H, S, accN, accP, accQ} = st, p = 1 / pool;
            if (!accN.some(x => x > 0)) return;
            st.hull = null;
            let state = st.hist;
            if (!state) {
                state = [newMass(), [], []];
                state[0].order.push(HIST_BINS);
                state[0][HIST_BINS] = state[1][HIST_BINS] = 1;
                state[2][HIST_BINS] = 0;
            }
            const cls = [], shield = {value: 0};
            for (let c = 0; c < 3; c++) {
                if (accN[c] <= 0 || accP[c] <= 0) continue;
                const d = accQ[c] / accP[c], lam = accP[c] / (n * d);
                cls[c] = [lam, d / H, HIST_EXTRA_ROLLS ? max(0, accN[c] / n - lam) : 0];
            }
            const joint = cls.filter(Boolean).length >= 2 &&
                histJointState(st, state, cls, n, H, p, S / H, shield);
            if (joint) state = joint;
            else {
                let remaining = S / H;
                for (const [count, P, Q] of [
                    [accN[0] + accN[1], accP[0] + accP[1], accQ[0] + accQ[1]],
                    [accN[2], accP[2], accQ[2]]
                ]) {
                    if (count <= 0 || P <= 0) continue;
                    const d = Q / P, lam = P / (n * d);
                    const extra = HIST_EXTRA_ROLLS ? max(0, count / n - lam) : 0;
                    shield.value = 0;
                    state = histTransit(histParticles(state), hitWeights(lam, p), lam, p, d / H, remaining, extra, shield);
                    remaining = max(0, remaining - shield.value);
                }
            }
            const [mass, mean, variance] = state;
            let surv = 0;
            for (const k of mass.order) surv += mass[k];
            if (!Number.isFinite(surv)) throw new RangeError('Non-finite survival for ' + st.id);
            st.n -= binomial(n, min(1, max(0, 1 - surv)), rng);
            if (surv <= 1e-12) st.n = 0;
            st.hist = null;
            if (!st.n) return;
            const kept = newMass();
            for (const k of mass.order) {
                const m = mass[k];
                if (m / surv <= 1e-9) continue;
                kept.order.push(k);
                kept[k] = m / surv;
            }
            if (kept.order.length > 1 || (kept.order.length && !kept[HIST_BINS])) st.hist = [kept, mean, variance];
        }

        // ShipType numerical kernel. Match PHP's order of operations at thresholds.
        // Integrate large hit counts at fixed points of the normal distribution.
        // Accumulate the first two moments without expanding stacks into ships.
        function deposit(mass, first, second, k, weight, hull) {
            if (mass[k] === undefined) mass.order.push(k);
            mass[k] = (mass[k] ?? 0) + weight;
            first[k] = (first[k] ?? 0) + weight * hull;
            second[k] = (second[k] ?? 0) + weight * hull * hull;
        }

        // Integrate large hit counts at fixed points of the normal distribution.
        function normalPoints() {
            let pts;

            if (HIST_QUAD != 12)
                return [[-1.7320508, 1 / 6], [0.0, 2 / 3], [1.7320508, 1 / 6]];
            pts = [];
            for (const z of [0.1103, 0.3360, 0.5785, 0.8565, 1.2131, 1.8262]) {
                pts.push([-z, 1 / 12]);
                pts.push([z, 1 / 12]);
            }
            return pts;
        }

        function hitWeights(lam, p) {
            let J, fr, j, n, n0, nn, r, w, wt, x;

            if (lam > HIST_LAMBDA_EXACT)
                return null;
            J = ceil(lam + 6 * sqrt(lam) + 6);
            w = new Array(J + 1).fill(0);
            if (p < 1e-9) {
                x = exp(-lam);
                for (j = 0; j <= J; j++) {
                    w[j] = x;
                    x *= lam / (j + 1);
                }
                return trimWeights(w);
            }
            // the number of shots n = lam / p is a real number: mix the two integers around it, same mean
            n = lam / p;
            n0 = floor(n);
            fr = n - n0;
            if (fr > 1 - 1e-9) {
                n0++;
                fr = 0.0;
            } else if (fr < 1e-9)
                fr = 0.0;
            for (const nw of [[n0, 1 - fr], [n0 + 1, fr]]) {
                [nn, wt] = nw;
                if (wt <= 0)
                    continue;
                if (p >= 1) {
                    if (nn <= J)
                        w[nn] += wt;
                    continue;
                }
                x = exp(nn * log1p(-p));
                r = p / (1 - p);
                for (j = 0; j <= J && j <= nn; j++) {
                    w[j] += wt * x;
                    x *= (nn - j) / (j + 1) * r;
                }
            }
            return trimWeights(w);
        }

        function trimWeights(w) {

            for (const [j, x] of w.entries())
                if (x < 1e-12)
                    w[j] = 0.0;
            return w;
        }

        function histJointState(stack, state, cls, N, H, p, s, shield) {
            let Zq, Zt, a0, a1, a2, bolts, dz, extras, mu, nz, pm, px, sdz, wb;

            bolts = [];
            extras = 0.0;
            for (const c of [1, 2]) {
                if (cls[c] === undefined)
                    continue;
                wb = hitWeights(cls[c][0], p);
                if (wb === null)
                    return null;
                bolts.push([cls[c][1], wb]);
                extras += cls[c][2];
            }
            Zq = []; // drizzle cases: [explosion tests, damage in hulls, probability]
            if (cls[0] === undefined)
                Zq.push([extras, 0.0, 1.0]);
            else {
                nz = stack.accN[0] / N;
                mu = stack.accP[0] / (N * H);
                // the drizzle total is taken hit by hit (same law as histTransit()): a ship goes under 70 % only in the tail
                // of the law when the mean lands just above it, which a few points of the law miss
                if (nz <= HIST_LAMBDA_EXACT) {
                    dz = mu / nz;
                    for (const [j, wj] of hitWeights(nz, p).entries())
                        if (wj >= HIST_JTRIM)
                            Zq.push([j + extras, j * dz, wj]);
                } else {
                    sdz = sqrt(max(0.0, stack.accQ[0] / (N * H * H) * (1 - min(1.0, p))));
                    for (const zz of normalPoints()) {
                        Zt = max(0.0, mu + zz[0] * sdz);
                        Zq.push([nz * Zt / mu + extras, Zt, zz[1]]);
                    }
                }
            }
            [pm, px] = histParticles(state);
            if (pm.length > HIST_PMAX) {
                // many hull levels in use: one point per level, at its mean hull
                pm = [];
                px = [];
                for (const b of state[0].order) {
                    const m = state[0][b];
                    pm.push(m);
                    px.push(state[1][b]);
                }
            }
            [a0, a1, a2] = histJoint(pm, px, Zq, bolts, s, shield);
            return histState(a0, a1, a2);
        }

        function flowLog(rate, top, bot, dl) {
            let T, a, b;

            T = 1 - MIN_PROB_TO_EXPLODE - 1e-9;
            a = min(T, top - dl);
            b = max(1e-12, bot - dl);
            if (a <= b)
                return 0.0;
            return rate * (a * log(a) - a - b * log(b) + b);
        }

        function boltCases(bolts) {
            let d1, d2, w1, w2, cases, cw, w, et, ed, cB, PW, PB, ord, k;
            // bolt cases: probability, number of bolts, places in the round (a single bolt: its three places), damages
            d1 = bolts[0][0];
            w1 = bolts[0][1];
            d2 = bolts[1] !== undefined ? bolts[1][0] : 0.0;
            w2 = bolts[1] !== undefined ? bolts[1][1] : [1.0];
            cases = [];
            cw = [];
            for (let j1 = 0; j1 < w1.length; j1++) {
                const x1 = w1[j1];
                if (x1 < HIST_JTRIM)
                    continue;
                for (let j2 = 0; j2 < w2.length; j2++) {
                    const x2 = w2[j2];
                    w = x1 * x2;
                    if (x2 < HIST_JTRIM || w < HIST_JTRIM)
                        continue;
                    if (j1 + j2 == 1)
                        cases.push([w, 1, [1 / 6, 0.5, 5 / 6], [j1 ? d1 : d2]]);
                    else {
                        [et, ed] = boltPlaces(j1, j2, d1, d2);
                        cases.push([w, j1 + j2, et, ed]);
                    }
                    cw.push(j1 * d1 + j2 * d2);
                }
            }

            cB = [];      // total bolt damage, sorted
            PW = [0.0];   // running sums of probability and probability x total damage
            PB = [0.0];
            ord = [];
            for (const [i, tot] of cw.map((v, k) => [k, v]).sort((a, b) => a[1] - b[1])) {
                k = cB.length;
                cB.push(tot);
                ord.push(cases[i]);
                PW.push(PW[k] + cases[i][0]);
                PB.push(PB[k] + cases[i][0] * tot);
            }
            return {cB, PW, PB, ord};
        }

        function shotLayouts(ne, et, ed, n, Z, s) {
            let lays, sc, sn, so, sb, c, t0, e, t1, dz, dn, c1;
            // the round, laid out once: per stretch of drizzle, the damage received at its end, its tests, those
            // that do not wear the hull (all while the flow lands on the shield, or brings no damage), then the
            // damage received after the bolt that ends it. A single bolt has one layout per place.
            lays = [];
            for (const tau of ne == 1 ? et : [0.0]) {
                sc = [];
                sn = [];
                so = [];
                sb = [];
                c = 0.0;
                t0 = 0.0;
                for (e = 0; e <= ne; e++) {
                    t1 = e < ne ? (ne == 1 ? tau : et[e]) : 1.0;
                    dz = Z * (t1 - t0);
                    dn = n * (t1 - t0);
                    t0 = t1;
                    c1 = c + dz;
                    sn.push(dn);
                    so.push((c1 <= s || dz <= 0) ? dn : (c >= s ? 0.0 : dn * (s - c) / dz));
                    sc.push(c1);
                    c = c1;
                    if (e < ne) {
                        c += ed[e];
                        sb.push(c);
                    }
                }
                lays.push([sc, sn, so, sb]);
            }
            return lays;
        }

        // The points to walk: [share, hull, log of hull]; light neighbours as one point. Points whose share is
        // thr or more are walked one by one. A group of light points starting at g ends before gEnd[g] (more than
        // 6 levels away, or across 70 %); its running sums sit from gOff[g] in gSm and gSf (made when needed).
        function walkPoints(gr, iD, iT, thr) {
            const {pm, px, lpx, span, T, gEnd, gOff, gSm, gSf, gF1, gL1} = gr;
            const np = px.length, wm = [], wf = [], wl = [];
            let i = iD;
            while (i < iT) {
                if (pm[i] >= thr) {
                    wm.push(pm[i]);
                    wf.push(px[i]);
                    wl.push(lpx[i]);
                    i++;
                    continue;
                }
                // light points from i: one group, up to its end, a heavy point or iT
                if (gEnd[i] === undefined) {
                    const g0 = px[i];
                    gOff[i] = gSm.length;
                    let gm = 0.0, gf = 0.0, j;
                    for (j = i; j < np; j++) {
                        const f = px[j];
                        if (j > i && (f - g0 > span || (f < T) != (g0 < T)))
                            break;
                        gm += pm[j];
                        gf += pm[j] * f;
                        gSm.push(gm);
                        gSf.push(gf);
                    }
                    gEnd[i] = j;
                }
                const end = min(gEnd[i], iT);
                let j = i + 1;
                while (j < end && pm[j] < thr) j++;
                const gi = gOff[i] + j - i - 1;
                if (gF1[gi] === undefined) {
                    const f1 = gSf[gi] / gSm[gi];
                    gF1[gi] = f1;
                    gL1[gi] = f1 < T ? log(f1) : 0.0;
                }
                wm.push(gSm[gi]);
                wf.push(gF1[gi]);
                wl.push(gL1[gi]);
                i = j;
            }
            return [wm, wf, wl];
        }

        // Joint damage distribution. Sort bolt combinations by total damage, then
        // split the hull distribution into destroyed, safe and explosion-prone ranges.
        // Only the last range needs a walk through the individual hits.
        function histJoint(pm, px, Zq, bolts, s, shield) {
            let tz, i, f, mj, b, x, q, lh, lq, h, h1, e, top;

            const B = HIST_BINS;
            const T = 1 - MIN_PROB_TO_EXPLODE - 1e-9;
            const LMIN = log(1e-12);
            const {cB, PW, PB, ord} = boltCases(bolts);
            const nc = cB.length;
            // the trimmed cases are given back to the cases kept (else those ships would count as destroyed)
            tz = 0.0;
            for (const zq of Zq)
                tz += zq[2];
            const tw = PW[nc];
            const norm = (tw > 0 && tz > 0) ? 1 / (tw * tz) : 1.0;
            // the shield absorbs the damage of the round up to the shield, whatever the hull
            const mt = pm.reduce((sum, m) => sum + m, 0);
            for (const zq of Zq) {
                const kA = firstAbove(cB, s - zq[1], false);
                shield.value += mt * norm * zq[2] * (PB[kA] + zq[1] * PW[kA] + s * (tw - PW[kA]));
            }
            [px, pm] = sortPairs(px, pm);
            const np = px.length;
            const lpx = []; // log of each hull, for the walks that start under 70 %
            for (const [i, f] of px.entries())
                lpx[i] = f < T ? log(f) : 0.0;
            // cost cap: above HIST_WALKS (hull points x drizzle cases x bolt cases), neighbouring walks that each carry less
            // than HIST_WALK_MIN of the type's ships are walked once, at their mean hull (within 6 levels, never across
            // 70 %). The heavy points are always walked one by one
            const light = (HIST_WALKS > 0 && np * Zq.length * nc > HIST_WALKS) ? HIST_WALK_MIN * mt : 0.0;
            const span = 6.0 / B;
            // shares sorted: w x share grows with share, so the points walked one by one are those from a rank on, and
            // the walk list of a range only depends on the range and that rank (kept in groups)
            const pms = Float64Array.from(pm).sort();
            const groups = new Map();
            const gr = {pm, px, lpx, span, T, gEnd: [], gOff: [], gSm: [], gSf: [], gF1: [], gL1: []};
            const a0 = newMass();
            const a1 = [];
            const a2 = [];
            for (const zq of Zq) {
                const [n, Z, wz] = zq;
                const rate = Z > 0 ? n / Z : 0.0; // tests of the flow per hull lost
                const dl = n > 0 ? 0.5 * Z / n : 0.0; // half the damage of one test: each test follows its own hit
                const nwz = norm * wz;
                // cases are sorted by damage: the cut points below only move up, so they are found by a forward scan
                let iD = 0, jT = 0;
                for (let k = 0; k < ord.length; k++) {
                    const cs = ord[k];
                    let [w, ne, et, ed] = cs;
                    w *= nwz;
                    const L = Z + cB[k] - s; // hull lost by a ship that survives the round
                    if (L <= 0) {
                        // all the damage stays on the shield: every hull is kept, each hit is a test at it
                        const nt = n + ne;
                        for (i = 0; i < np; i++) {
                            f = px[i];
                            mj = w * pm[i];
                            if (f < T)
                                mj *= pow(f, nt);
                            b = floor(f * B);
                            deposit(a0, a1, a2, b, mj, f);
                        }
                        continue;
                    }
                    // points before iD are destroyed (hull left under a billionth), points from iT on end at 70 % or more
                    const xD = L + 1e-9;
                    while (iD < np && !(px[iD] > xD))
                        iD++;
                    // every point destroyed: so are they in the next cases, which bring more damage
                    if (iD >= np)
                        break;
                    const xT = L + T;
                    while (jT < np && !(px[jT] > xT || px[jT] === xT))
                        jT++;
                    const iT = max(iD, jT);
                    for (i = iT; i < np; i++) {
                        x = px[i] - L;
                        mj = w * pm[i];
                        b = floor(x * B);
                        deposit(a0, a1, a2, b, mj, x);
                    }
                    if (iT <= iD)
                        continue;
                    const lays = shotLayouts(ne, et, ed, n, Z, s);
                    const [sc, sn, so, sb] = lays[0];
                    const nl = lays.length;
                    let lo = 0, hi = np;
                    while (lo < hi) {
                        const mid = (lo + hi) >>> 1;
                        if (w * pms[mid] >= light) hi = mid;
                        else lo = mid + 1;
                    }
                    const gk = (iD * (np + 1) + iT) * (np + 1) + lo;
                    let walk = groups.get(gk);
                    if (walk === undefined) {
                        walk = walkPoints(gr, iD, iT, lo < np ? pms[lo] : Infinity);
                        groups.set(gk, walk);
                    }
                    const [wm, wf, wl] = walk;
                    for (let i = 0; i < wf.length; i++) {
                        const f = wf[i];
                        x = f - L;   // hull at the end of the round, under 70 % here
                        q = 0.0;       // chance to survive every test of the round
                        if (ne == 0) {
                            // no bolt: one stretch of drizzle (n > 0 here, since the case brings damage)
                            if (f < T) {
                                lh = wl[i];
                                lq = so[0] * lh + flowLog(rate, f, x, dl);
                            } else
                                lq = flowLog(rate, f, x, dl);
                            if (lq >= LMIN)
                                q = exp(lq);
                        } else if (ne == 1) {
                            // one bolt at each of its places: drizzle, the bolt, drizzle to the end of the round
                            const fa0 = min(T, f - dl); // the first stretch starts at f
                            let ga0 = null;
                            for (const ly of lays) {
                                h = f;
                                lh = f < T ? wl[i] : null; // log of h, when known
                                lq = 0.0;
                                if (ly[1][0] > 0) {
                                    h1 = ly[0][0] > s ? f - (ly[0][0] - s) : f;
                                    if (h1 < T) {
                                        if (h < T)
                                            lq = ly[2][0] * lh;
                                        if (h1 < h) {
                                            const fb = max(1e-12, h1 - dl);
                                            if (fa0 <= fb)
                                                lq += 0.0;
                                            else {
                                                if (ga0 === null)
                                                    ga0 = fa0 * log(fa0) - fa0;
                                                lq += rate * (ga0 - fb * log(fb) + fb);
                                            }
                                            lh = log(h1);
                                            h = h1;
                                        }
                                    } else
                                        h = h1;
                                }
                                if (ly[3][0] > s) {
                                    h = f - (ly[3][0] - s);
                                    lh = null;
                                }
                                if (h < T) {
                                    if (lh === null)
                                        lh = log(h);
                                    lq += lh;
                                }
                                if (ly[1][1] > 0) {
                                    if (h < T) {
                                        if (lh === null)
                                            lh = log(h);
                                        lq += ly[2][1] * lh;
                                    }
                                    if (x < h)
                                        lq += flowLog(rate, h, x, dl);
                                }
                                if (lq >= LMIN)
                                    q += exp(lq);
                            }
                            q /= nl;
                        } else {
                            h = f;
                            lh = f < T ? wl[i] : null;
                            lq = 0.0;  // log of the chance to survive every test so far
                            e = 0;
                            if (f >= T) {
                                // no test can explode the ship while the damage received stays under s + f - 70 %: start
                                // at the stretch whose bolt passes it
                                top = s + f - T;
                                while (e < ne && sb[e] <= top)
                                    e++;
                                if (e > 0 && sb[e - 1] > s)
                                    h = f - (sb[e - 1] - s);
                            }
                            for (; e <= ne; e++) {
                                if (sn[e] > 0) {
                                    h1 = sc[e] > s ? f - (sc[e] - s) : f;
                                    if (h1 < T) {
                                        if (h < T) {
                                            if (lh === null)
                                                lh = log(h);
                                            lq += so[e] * lh;
                                        }
                                        if (h1 < h) {
                                            lq += flowLog(rate, h, h1, dl);
                                            lh = log(h1);
                                            h = h1;
                                        }
                                    } else if (h1 < h) {
                                        h = h1;
                                        lh = null;
                                    }
                                }
                                if (e < ne) {
                                    if (sb[e] > s) {
                                        h = f - (sb[e] - s);
                                        lh = null;
                                    }
                                    if (h < T) {
                                        if (lh === null)
                                            lh = log(h);
                                        lq += lh;
                                        if (lq < LMIN)
                                            break;
                                    }
                                }
                            }
                            if (lq >= LMIN)
                                q = exp(lq);
                        }
                        if (q <= 0)
                            continue;
                        mj = w * wm[i] * q;
                        b = floor(x * B);
                        deposit(a0, a1, a2, b, mj, x);
                    }
                }
            }
            return [a0, a1, a2];
        }

        // Interleave light and heavy bolts at evenly spaced positions. Only the
        // positions depend solely on counts, so the cache never holds player data.
        function boltPlaces(j1, j2, d1, d2) {
            let d, heavy, i1, i2, key, t, x1, x2;


            key = j1 + '|' + j2;
            if (places[key] === undefined) {
                t = [];
                heavy = [];
                i1 = 1;
                i2 = 1;
                while (i1 <= j1 || i2 <= j2) {
                    x1 = i1 <= j1 ? i1 / (j1 + 1) : 2.0;
                    x2 = i2 <= j2 ? i2 / (j2 + 1) + 1e-9 : 2.0;
                    if (x1 < x2) {
                        t.push(x1);
                        heavy.push(false);
                        i1++;
                    } else {
                        t.push(x2);
                        heavy.push(true);
                        i2++;
                    }
                }
                places[key] = [t, heavy];
            }
            d = [];
            for (const x of places[key][1])
                d.push(x ? d2 : d1);
            return [places[key][0], d];
        }

        // Represent a hull bin by one or two points, preserving its mean and spread.
        function histParticles(state) {
            let mass, mean, minVar, pm, px, sd, variance;

            [mass, mean, variance] = state;
            pm = [];
            px = [];
            minVar = 0.01 / (HIST_BINS * HIST_BINS); // spread under a tenth of a level
            for (const b of mass.order) {
                const m = mass[b];
                if (variance[b] <= minVar) {
                    pm.push(m);
                    px.push(mean[b]);
                    continue;
                }
                sd = sqrt(variance[b]);
                pm.push(m / 2);
                px.push(max(1e-12, mean[b] - sd));
                pm.push(m / 2);
                px.push(min(1.0, mean[b] + sd));
            }
            return [pm, px];
        }

        // One damage class. Walk the hit distribution directly for low rates and
        // use quadrature for high rates. Update the shield left for the next class.
        function histTransit(parts, w, lam, p, d, s, extra, shield) {
            let B, J, T, a0, a1, a2, above, dmg, f, first, g, h, hi, hps, j, j0, k, lo, mj, n, pm, px, q, sd, top, wj, x;

            B = HIST_BINS;
            T = 1 - MIN_PROB_TO_EXPLODE - 1e-9;
            [pm, px] = parts;
            a0 = newMass(); // per level: mass
            a1 = []; // mass x hull
            a2 = []; // mass x hull^2
            if (w !== null) {
                J = w.length - 1;
                for (j = 0; j <= J; j++)
                    shield.value += w[j] * min(j * d, s);
                for (let i = 0; i < pm.length; i++) {
                    const m = pm[i];
                    f = px[i];
                    q = 1.0;                   // chance to survive every explosion test so far
                    g = (f < T) ? f : 1.0;  // sum over the gaps between hits of the chance to survive one test there
                    x = f;
                    for (j = 0; j <= J; j++) {
                        if (j > 0) {
                            dmg = j * d - s;
                            if (dmg > 0) {
                                x = f - dmg;
                                if (x <= 1e-12)
                                    break;
                            }
                            if (x < T) {
                                q *= x;
                                if (q < 1e-12)
                                    break;
                                g += x;
                            } else
                                g += 1.0;
                        }
                        if (w[j] <= 0)
                            continue;
                        mj = m * w[j] * q;
                        if (extra > 0 && g < j + 1)
                            mj *= exp(-extra * (1 - g / (j + 1)));
                        k = floor(x * B);
                        if (k > B)
                            k = B;
                        deposit(a0, a1, a2, k, mj, x);
                    }
                }
                return histState(a0, a1, a2);
            }
            // many hits per ship: HIST_QUAD hit counts with the same mean and variance stand for the whole law. Twelve
            // equal-weight points of the normal law: with three, when the mean lands just above 70 % hull, two thirds of
            // the ships never rolled a test
            sd = sqrt(lam * (1 - min(1.0, p)));
            hps = [];
            for (const zz of normalPoints())
                hps.push([lam + zz[0] * sd, zz[1]]);
            for (const hp of hps) {
                [j, wj] = hp;
                shield.value += wj * min(j * d, s);
                // hits fully absorbed by the shield, and hits that reach the hull. j is not a whole number: when all
                // its damage stays under the shield, every hit is absorbed (else the hull would come out above f)
                j0 = (j * d <= s) ? j : floor(s / d);
                n = j - j0;
                for (let i = 0; i < pm.length; i++) {
                    const m = pm[i];
                    f = px[i];
                    q = (f < T) ? pow(f, j0) : 1.0;
                    g = (j0 + 1) * ((f < T) ? f : 1.0);
                    x = f;
                    if (n > 0) {
                        first = f - ((j0 + 1) * d - s); // hull after the first hit that gets through
                        x = first - (n - 1) * d;
                        if (x <= 1e-12)
                            continue;
                        if (n <= 64) {
                            for (k = 0, h = first; k < n; k++, h -= d) {
                                if (h < T) {
                                    q *= h;
                                    g += h;
                                } else
                                    g += 1.0;
                            }
                        } else {
                            // product of the hulls under the threshold, through the integral of ln(h)
                            top = min(first, T);
                            above = (first >= T) ? min(n, floor((first - T) / d) + 1) : 0;
                            g += above + (n - above) * (top + x) / 2;
                            if (top > x) {
                                lo = max(1e-12, x - d / 2);
                                hi = top + d / 2;
                                q *= exp(((hi * log(hi) - hi) - (lo * log(lo) - lo)) / d);
                            } else if (x < T)
                                q *= x;
                        }
                    }
                    if (extra > 0 && g < j + 1)
                        q *= exp(-extra * (1 - g / (j + 1)));
                    if (q < 1e-12)
                        continue;
                    mj = m * wj * q;
                    k = min(B, floor(x * B));
                    deposit(a0, a1, a2, k, mj, x);
                }
            }
            return histState(a0, a1, a2);
        }

        function histState(a0, a1, a2) {
            let mean, variance;

            mean = [];
            variance = [];
            for (const k of a0.order) {
                const m = a0[k];
                if (m > 0) {
                    mean[k] = a1[k] / m;
                    variance[k] = max(0.0, a2[k] / m - mean[k] * mean[k]);
                } else {
                    mean[k] = k / HIST_BINS;
                    variance[k] = 0.0;
                }
            }
            return [a0, mean, variance];
        }


        // BattleReport. Keep the final combat round distinct from the repaired fleet.
        function snapshot(side, field = 'n') {
            const fleets = Object.create(null);
            for (const [fid, zeros] of side.template) fleets[fid] = {...zeros};
            for (const st of side) fleets[st.fid][st.id] = st[field];
            return fleets;
        }

        function account(side, attacking, data) {
            const losses = [0, 0, 0], preLosses = [0, 0, 0], debris = [0, 0];
            const byFleet = new Map();
            for (const st of side) {
                const {unit, fid} = st, role = unit.class, lost = st.start - st.n;
                const prob = st.pirate ? 1 : role === 'Ship' ? SHIP_REPAIR_PROB : DEFENSE_REPAIR_PROB;
                const permanent = round(lost * (1 - prob));
                st.repaired = lost - permanent;
                st.final = st.n + st.repaired;
                for (let r = 0; r < 3; r++) {
                    preLosses[r] += lost * unit.cost[r];
                    losses[r] += permanent * unit.cost[r];
                    if (!Number.isSafeInteger(preLosses[r])) throw new RangeError('Resource total exceeds safe integer range');
                }
                if (unit.nodebris) continue;
                const count = REPAIRED_DO_DEBRIS ? lost : permanent;
                if (attacking) {
                    // PHP applies the attacker factor once per fleet and role.
                    if (!byFleet.has(fid)) byFleet.set(fid, new Map());
                    const roles = byFleet.get(fid);
                    if (!roles.has(role)) roles.set(role, [0, 0]);
                    for (let r = 0; r < 2; r++) roles.get(role)[r] += count * unit.cost[r];
                } else {
                    for (let r = 0; r < 2; r++) debris[r] += count * unit.cost[r] * data.debris[role];
                }
            }
            for (const roles of byFleet.values()) for (const [role, cost] of roles)
                for (let r = 0; r < 2; r++) debris[r] += cost[r] * data.debris[role];
            return {preLosses, losses, debris, repaired: snapshot(side, 'repaired'), survivors: snapshot(side, 'final')};
        }

        // Round / Battle. Both sides fire before either loses ships.
        return function simulate({attackers, defenders, target = {}}, data, seed) {
            const rng = new Random(seed);
            const a = group(attackers, data.units), d = group(defenders, data.units);
            const history = [{attackers: snapshot(a), defenders: snapshot(d)}];
            let A = a, D = d;
            for (let i = 0; i < ROUNDS && A.length && D.length; i++) {
                const na = total(A), nd = total(D);
                if (!(na <= HIST_EXACT_UNITS && nd <= HIST_EXACT_UNITS && HIST_EXACT_HITS > 0 &&
                      exactSides([A, D], rng))) {
                    const fireA = shotTable(A, D, rng), fireD = shotTable(D, A, rng);
                    for (const st of D) receiveShots(st, fireA, rng);
                    for (const st of A) receiveShots(st, fireD, rng);
                }
                for (const st of D) resolve(st, nd, rng);
                for (const st of A) resolve(st, na, rng);
                history.push({attackers: snapshot(a), defenders: snapshot(d)});
                A = A.filter(st => st.n);
                D = D.filter(st => st.n);
            }
            const winner = A.length && !D.length ? 'attacker' : D.length && !A.length ? 'defender' : 'draw';
            const attacker = account(a, true, data), defender = account(d, false, data);
            const debris = attacker.debris.map((v, i) => v + defender.debris[i]);
            // MissionCaseAttack uses only this battle's debris, before any moon consumes it.
            const eligible = !Number(target.id_luna) && Number(target.planet_type ?? 1) === 1 && !Number(target.lair_tier);
            const moonChance = eligible ? min(data.moon.cap, round((debris[0] + debris[1]) / 100000 * data.moon.factor)) : 0;
            return {winner, rounds: history.length - 1, history, attacker, defender, debris, moonChance};
        };
    }

    // Reuse the numerical functions across a batch. Treat the data blob as immutable.
    const engines = new WeakMap();
    function simulate(input, data, seed = 0) {
        if (!engines.has(data.constants)) engines.set(data.constants, makeEngine(data.constants));
        return engines.get(data.constants)(input, data, seed);
    }
    const api = Object.freeze({ENGINE_VERSION, simulate});
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    else root.RisistarCombat = api;
})(globalThis);
