import assert from 'node:assert/strict';
import test from 'node:test';
import {
    appendRows, clampRange, declutter, extractPayload, hasData, mergeSettings, normalizeSpec, parseSpec, presetBounds, revive, sameRange,
} from '../../resources/js/chart/spec.js';

test('discrete attributes override the JSON spec so plain HTML can use every trait', () => {
    const spec = parseSpec({
        chart: JSON.stringify({ type: 'line', cursor: 'cross', series: [{ key: 'a', name: 'A' }] }),
        chartType: 'column',
        chartCursor: 'multi',
        chartZoom: 'xy',
        chartRefresh: '15',
        chartLegend: 'false',
        chartSync: 'dash',
    });

    assert.equal(spec.type, 'column');
    assert.equal(spec.cursor, 'multi');
    assert.deepEqual([spec.zoom.x, spec.zoom.y], [true, true]);
    assert.equal(spec.refresh, 15);
    assert.equal(spec.legend, false);
    assert.equal(spec.sync, 'dash');
});

test('mouse-wheel zoom is opt-in so page scrolling is never hijacked', () => {
    assert.equal(parseSpec({ chartType: 'line' }).zoom.wheel, false);
    assert.equal(parseSpec({ chartZoom: 'x' }).zoom.wheel, false);
    assert.equal(parseSpec({ chartZoom: 'x wheel' }).zoom.wheel, true);
});

test('works with attributes only and falls back to safe defaults', () => {
    const spec = parseSpec({ chartType: 'nonsense', chartCursor: 'weird', chartZoom: 'off' });

    assert.equal(spec.type, 'line');
    assert.equal(spec.cursor, 'cross');
    assert.deepEqual([spec.zoom.x, spec.zoom.y], [false, false]);
});

test('rejects broken JSON loudly', () => {
    assert.throws(() => parseSpec({ chart: '{oops' }), /不是合法 JSON/);
});

test('drops unknown export formats and time units', () => {
    const spec = parseSpec({
        chart: JSON.stringify({
            export: { formats: ['png', 'exe', 'csv'] },
            time: { unit: 'fortnight', ranges: ['1M', 'bogus'], granularity: ['week', 'x'] },
        }),
    });

    assert.deepEqual(spec.export.formats, ['png', 'csv']);
    assert.equal(spec.time.unit, 'day');
    assert.deepEqual(spec.time.ranges, ['1M']);
    assert.deepEqual(spec.time.granularity, ['week']);
});

test('range presets anchor on the last data point', () => {
    const day = 86400000;
    const min = Date.UTC(2024, 0, 1);
    const max = Date.UTC(2024, 11, 31);

    assert.deepEqual(presetBounds('1W', min, max), [max - 7 * day, max]);
    assert.deepEqual(presetBounds('YTD', min, max), [Date.UTC(2024, 0, 1), max]);
    assert.deepEqual(presetBounds('all', min, max), [min, max]);
    assert.equal(presetBounds('nope', min, max), null);
    assert.equal(presetBounds('1M', NaN, max), null);
    assert.equal(presetBounds('1Y', min, max)[0], min);
});

test('range clamp and compare tolerate noisy remote values', () => {
    assert.deepEqual(clampRange(-1, 2), { start: 0, end: 1 });
    assert.deepEqual(clampRange(0.8, 0.2), { start: 0.2, end: 0.8 });
    assert.equal(clampRange('x', 1), null);
    assert.equal(sameRange({ start: 0.1, end: 0.5 }, { start: 0.1001, end: 0.5001 }), true);
    assert.equal(sameRange({ start: 0.1, end: 0.5 }, { start: 0.2, end: 0.5 }), false);
});

test('declutter keeps the most extreme label of an overlapping cluster', () => {
    const items = [
        { x: 0, y: 0, priority: 1 },
        { x: 10, y: 0, priority: 9 },
        { x: 20, y: 0, priority: 2 },
        { x: 200, y: 0, priority: 0 },
    ];

    assert.deepEqual(declutter(items, 36), [false, true, false, true]);
    assert.deepEqual(declutter(items, 0), [true, true, true, true]);
});

test('revive turns JsonParser colour/percent notation into factory values', () => {
    const factory = { color: (v) => `color:${v}`, percent: (v) => `pct:${v}` };

    assert.deepEqual(
        revive({ fill: { type: 'Color', value: '#f00' }, w: [{ type: 'Percent', value: 50 }], n: 1 }, factory),
        { fill: 'color:#f00', w: ['pct:50'], n: 1 },
    );
});

test('mergeSettings is recursive and refuses prototype pollution keys', () => {
    const target = { a: { b: 1 } };

    mergeSettings(target, JSON.parse('{"a":{"c":2},"__proto__":{"polluted":true}}'));

    assert.deepEqual(target.a, { b: 1, c: 2 });
    assert.equal({}.polluted, undefined);
});

test('extractPayload accepts rows, chart-scoped payloads and bare arrays', () => {
    assert.deepEqual(extractPayload([{ a: 1 }]).rows, [{ a: 1 }]);
    assert.deepEqual(extractPayload({ chart: [{ a: 1 }] }).rows, [{ a: 1 }]);
    assert.deepEqual(extractPayload({ chart: { append: [{ a: 2 }], zoom: { start: 0, end: 1 } } }).append, [{ a: 2 }]);
    assert.deepEqual(extractPayload({ rows: [1] }).rows, [1]);
    assert.deepEqual(extractPayload(null), {});
});

test('rolling window keeps the newest points', () => {
    assert.deepEqual(appendRows([1, 2, 3], [4, 5], 4), [2, 3, 4, 5]);
    assert.deepEqual(appendRows([1], [2], 0), [1, 2]);
});

test('hasData treats no rows, empty rows and all-null values as empty', () => {
    const spec = { series: [{ key: 'a' }, { key: 'b' }] };

    assert.equal(hasData([], spec), false);
    assert.equal(hasData(undefined, spec), false);
    assert.equal(hasData([{ a: null, b: '' }, { a: undefined }], spec), false);
    assert.equal(hasData([{ a: null, b: 0 }], spec), true);
    assert.equal(hasData([{ a: '12.5' }], spec), true);
    assert.equal(hasData([{ x: 1 }], { series: [] }), true);
});

test('normalizeSpec keeps only known mark kinds', () => {
    const spec = normalizeSpec({ marks: [{ kind: 'line', value: 1 }, { kind: 'evil' }, null, { kind: 'period', from: 1, to: 2 }] });

    assert.deepEqual(spec.marks.map((mark) => mark.kind), ['line', 'period']);
    assert.deepEqual(normalizeSpec({}).marks, []);
});

test('emptyCursor is off by default and can be switched on by attribute or spec', () => {
    assert.equal(normalizeSpec({}).emptyCursor, false);
    assert.equal(normalizeSpec({ emptyCursor: true }).emptyCursor, true);
    assert.equal(parseSpec({ chartEmptyCursor: 'true' }).emptyCursor, true);
    assert.equal(parseSpec({ chart: JSON.stringify({ emptyCursor: true }), chartEmptyCursor: 'false' }).emptyCursor, false);
});

test('native amCharts UI attributes are separate switches under driverOptions.amcharts', () => {
    assert.equal(normalizeSpec({}).driverOptions.amcharts, undefined);
    assert.deepEqual(parseSpec({ chartZoomOutButton: 'false' }).driverOptions.amcharts, { zoomOutButton: false });
    assert.deepEqual(parseSpec({ chartAxisTooltips: 'x' }).driverOptions.amcharts, { xAxisTooltip: true, yAxisTooltip: false });
    assert.deepEqual(parseSpec({ chartAxisTooltips: 'none' }).driverOptions.amcharts, { xAxisTooltip: false, yAxisTooltip: false });
    assert.deepEqual(parseSpec({ chartRenderer: 'SVG' }).driverOptions.amcharts, { renderer: 'svg' });
    assert.deepEqual(parseSpec({ chartRenderer: 'CANVAS' }).driverOptions.amcharts, { renderer: 'canvas' });
    assert.deepEqual(parseSpec({ chartRenderer: 'webgl' }).driverOptions.amcharts, { renderer: 'svg' });
    assert.deepEqual(
        parseSpec({ chart: JSON.stringify({ driverOptions: { amcharts: { raw: 1 } } }), chartZoomOutButton: 'true', chartAxisTooltips: 'xy' }).driverOptions.amcharts,
        { raw: 1, zoomOutButton: true, xAxisTooltip: true, yAxisTooltip: true },
    );
});
