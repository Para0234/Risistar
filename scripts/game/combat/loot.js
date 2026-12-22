'use strict';
// calculateSteal() of the server for a hold that starts empty. stocks: the plunderable [metal, crystal, deuterium].
globalThis.splitLoot = function ([m, c, d], room) {
    const metal = Math.min(room / 3, m);
    room -= metal;
    const crystal = Math.min(room / 2, c);
    room -= crystal;
    const deut = Math.min(room, d);
    room -= deut;
    const extra = Math.min(room / 2, m - metal);
    return [metal + extra, crystal + Math.min(room - extra, c - crystal), deut];
};
