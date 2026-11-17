import assert from 'node:assert/strict';
import test from 'node:test';

import { createPacer, minDelayOf } from '../../resources/js/linker/pace.js';

function fakeTime() {
    let now = 0;
    let nextId = 1;
    const timers = new Map();

    return {
        clock: () => now,
        setTimer(fn, ms) {
            const id = nextId++;
            timers.set(id, { fn, at: now + ms });

            return id;
        },
        clearTimer(id) {
            timers.delete(id);
        },
        advance(ms) {
            now += ms;

            for (const [id, timer] of [...timers].sort((a, b) => a[1].at - b[1].at)) {
                if (timer.at <= now && timers.has(id)) {
                    timers.delete(id);
                    timer.fn();
                }
            }
        },
    };
}

function button() {
    return { tagName: 'BUTTON', disabled: false };
}

function field() {
    return { tagName: 'INPUT', disabled: false, value: '' };
}

test('min delay is read from the host and invalid values disable pacing', () => {
    assert.equal(minDelayOf({ dataset: { linkerMinDelay: '800' } }), 800);
    assert.equal(minDelayOf({ dataset: { linkerMinDelay: '0' } }), 0);
    assert.equal(minDelayOf({ dataset: { linkerMinDelay: '-5' } }), 0);
    assert.equal(minDelayOf({ dataset: { linkerMinDelay: 'abc' } }), 0);
    assert.equal(minDelayOf({ dataset: {} }), 0);
});

test('button stays disabled after mount until the delay passes', async () => {
    const time = fakeTime();
    const pacer = createPacer(time);
    const el = button();
    let calls = 0;

    pacer.arm(el, 800);
    assert.equal(el.disabled, true);

    assert.equal(await pacer.admit(el, 800, () => ++calls), null);
    assert.equal(calls, 0);

    time.advance(799);
    assert.equal(el.disabled, true);
    time.advance(1);
    assert.equal(el.disabled, false);

    assert.equal(await pacer.admit(el, 800, () => ++calls), 1);
});

test('too fast button triggers are dropped until response and delay both pass', async () => {
    const time = fakeTime();
    const pacer = createPacer(time);
    const el = button();
    let calls = 0;

    assert.equal(await pacer.admit(el, 800, () => ++calls), 1);
    assert.equal(el.disabled, true);

    time.advance(300);
    assert.equal(await pacer.admit(el, 800, () => ++calls), null);
    assert.equal(calls, 1);

    time.advance(500);
    assert.equal(el.disabled, false);
    assert.equal(await pacer.admit(el, 800, () => ++calls), 2);
});

test('slow responses keep the button locked past the delay', async () => {
    const time = fakeTime();
    const pacer = createPacer(time);
    const el = button();
    let finish;

    const pending = pacer.admit(el, 800, () => new Promise((resolve) => {
        finish = resolve;
    }));

    time.advance(2000);
    assert.equal(el.disabled, true);
    assert.equal(await pacer.admit(el, 800, () => 'second'), null);

    finish('first');
    assert.equal(await pending, 'first');
    assert.equal(el.disabled, false);
});

test('originally disabled buttons stay disabled after the lock', async () => {
    const time = fakeTime();
    const pacer = createPacer(time);
    const el = { tagName: 'BUTTON', disabled: true };

    pacer.arm(el, 800);
    time.advance(800);

    assert.equal(el.disabled, true);
});

test('fields are never disabled and send only the latest trigger afterwards', async () => {
    const time = fakeTime();
    const pacer = createPacer(time);
    const el = field();
    const sent = [];

    await pacer.admit(el, 800, () => sent.push('a'));
    assert.equal(el.disabled, false);

    time.advance(100);
    assert.equal(await pacer.admit(el, 800, () => sent.push('b')), null);
    time.advance(100);
    assert.equal(await pacer.admit(el, 800, () => sent.push('c')), null);
    assert.deepEqual(sent, ['a']);

    time.advance(600);
    assert.deepEqual(sent, ['a', 'c']);
});

test('zero delay never interferes', async () => {
    const pacer = createPacer(fakeTime());
    const el = button();

    pacer.arm(el, 0);
    assert.equal(el.disabled, false);
    assert.equal(await pacer.admit(el, 0, () => 'a'), 'a');
    assert.equal(await pacer.admit(el, 0, () => 'b'), 'b');
    assert.equal(el.disabled, false);
});
