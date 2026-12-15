import test from 'node:test';
import assert from 'node:assert/strict';
import { layers, occupancy, shade } from '../resources/js/overlap.js';

const visits = [
    {id: '1', start: 600, end: 630},
    {id: '2', start: 630, end: 660},
    {id: '3', start: 600, end: 660},
];

test('consecutive visits share capacity and edits exclude the original', () => {
    assert.equal(occupancy(visits, 600, 660, '3').peak, 2);
    assert.equal(occupancy(visits, 620, 640).peak, 3);
    assert.equal(occupancy(visits, 660, 720).peak, 1);
});

test('layers follow calendar order and reuse freed space', () => {
    assert.deepEqual([...layers(visits)], [['3', 0], ['1', 1], ['2', 1]]);
});

test('palette uses contrast, short hex and a 60 percent cap', () => {
    assert.equal(shade('#fff', 0).color, '#000');
    assert.equal(shade('#000', 0).color, '#fff');
    assert.equal(shade('#d97706', 1).background, 'rgb(223,139,43)');
    assert.deepEqual(shade('#be185d', 4), shade('#be185d', 9));
});

test('1000 schedules agree with an independent minute-by-minute capacity check', () => {
    let seed = 42;
    const random = max => {
        seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
        return seed % max;
    };
    for (let trial = 0; trial < 1000; trial++) {
        const events = Array.from({length:random(25)}, (_,i) => {
            const start = random(180);
            return {id:String(i), start, end:start + 1 + random(90)};
        });
        const start = random(180), end = start + 1 + random(90);
        const ignore = String(random(25));
        let expected = 1;
        for (let t=start; t<end; t++) {
            expected = Math.max(expected, 1 + events.filter(e => e.id !== ignore && e.start <= t && e.end > t).length);
        }
        assert.equal(occupancy(events, start, end, ignore).peak, expected);
        const order = layers(events);
        for (const a of events) for (const b of events) {
            if (a !== b && a.start < b.end && b.start < a.end) assert.notEqual(order.get(a.id), order.get(b.id));
        }
    }
});
