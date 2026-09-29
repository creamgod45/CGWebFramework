import assert from 'node:assert/strict';
import test from 'node:test';
import { addDateDays, addDateMonths, calendarDates, formatIsoDate, parseIsoDate } from '../../resources/js/dateMath.js';

test('parses only real ISO calendar dates', () => {
    assert.deepEqual(parseIsoDate('2028-02-29'), { year: 2028, month: 2, day: 29 });
    assert.equal(parseIsoDate('2027-02-29'), null);
    assert.equal(parseIsoDate('2026-2-01'), null);
});

test('moves dates across month boundaries in UTC', () => {
    assert.equal(addDateDays('2026-01-31', 1), '2026-02-01');
    assert.equal(addDateDays('2028-03-01', -1), '2028-02-29');
});

test('clamps month movement to the target month', () => {
    assert.equal(addDateMonths('2026-01-31', 1), '2026-02-28');
    assert.equal(addDateMonths('2028-01-31', 1), '2028-02-29');
});

test('builds six complete calendar weeks from configured week start', () => {
    const monday = calendarDates(2026, 9, 1);
    const sunday = calendarDates(2026, 9, 0);
    assert.equal(monday.length, 42);
    assert.equal(monday[0], '2026-08-31');
    assert.equal(sunday[0], '2026-08-30');
});

test('formats supported date display tokens', () => {
    assert.equal(formatIsoDate('2026-09-08', 'd/m/Y'), '08/09/2026');
    assert.equal(formatIsoDate('invalid', 'Y/m/d'), '');
});
