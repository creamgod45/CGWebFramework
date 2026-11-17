import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import {
    adaptController, KNOWN_CAPABILITIES, negotiate, registerChartDriver, requiredCapabilities, resolveDriver,
    setDefaultChartDriver, unregisterChartDriver, validateDescriptor, waitForChartDriver,
} from '../../resources/js/chart/driver.js';
import memory, { mounted, resetMemoryCharts } from '../../resources/js/chart/drivers/memory/index.js';
import { assertChart, contractRows, contractSpec, fakeChartElement, runDriverContract } from '../../resources/js/chart/testing.js';
import { normalizeSpec, parseSpec } from '../../resources/js/chart/spec.js';

const fixtures = JSON.parse(readFileSync(new URL('../Fixtures/chart-capabilities.json', import.meta.url)));
const manifests = ['amcharts', 'chartjs', 'memory'].map((name) => JSON.parse(
    readFileSync(new URL(`../../resources/js/chart/drivers/${name}/driver.json`, import.meta.url)),
));

test('requiredCapabilities matches the shared fixtures (PHP asserts the same file)', () => {
    fixtures.forEach((fixture) => {
        const spec = normalizeSpec(fixture.spec);

        assert.deepEqual(requiredCapabilities(spec, fixture.driver), fixture.required, fixture.name);
    });
});

test('every shipped manifest only declares known capabilities', () => {
    manifests.forEach((manifest) => {
        assert.ok(manifest.capabilities.length > 0);
        manifest.capabilities.forEach((name) => assert.ok(KNOWN_CAPABILITIES.has(name), `${manifest.name}: ${name}`));
    });
});

test('descriptor validation explains what is wrong', () => {
    assert.deepEqual(validateDescriptor({ ...memory }), []);
    assert.ok(validateDescriptor({ name: 'Bad Name', capabilities: [], load: 1 }).length >= 3);
    assert.match(validateDescriptor({ ...memory, capabilities: ['type:line', 'zom'] }).join(), /未知的能力 "zom"/);
    assert.throws(() => registerChartDriver({ name: 'x' }), /不合格/);
});

test('registry resolves the default and names missing drivers helpfully', () => {
    registerChartDriver(memory);
    setDefaultChartDriver('memory');

    assert.equal(resolveDriver({}).name, 'memory');
    assert.equal(resolveDriver({ driver: 'memory' }).name, 'memory');
    assert.throws(() => resolveDriver({ driver: 'ghost' }), /找不到驅動 \[ghost\].*memory/);

    unregisterChartDriver('memory');
    setDefaultChartDriver('amcharts');
});

test('negotiate degrades unsupported traits safely and reports what was missing', () => {
    const spec = normalizeSpec({
        type: 'column', categoryField: 'm', cursor: 'multi', sync: 'g', scrollbar: { x: true },
        zoom: { x: true, mode: 'pan' }, marks: [{ kind: 'line' }], export: { formats: ['png', 'pdf'] }, hook: 'h',
        series: [{ key: 'a', name: 'A', axis: 2, labels: { angle: 0 }, stacked: true }],
        driverOptions: { demo: { merge: { a: 1 } } },
    });
    const plan = negotiate(spec, ['type:column', 'cursor', 'zoom', 'export:png', 'legend'], 'demo');

    assert.equal(plan.fatal, null);
    assert.equal(plan.spec.cursor, 'cross');
    assert.equal(plan.spec.sync, undefined);
    assert.equal(plan.spec.scrollbar, undefined);
    assert.equal(plan.spec.zoom.mode, 'select');
    assert.deepEqual(plan.spec.marks, []);
    assert.deepEqual(plan.spec.export.formats, ['png']);
    assert.equal(plan.spec.hook, undefined);
    assert.equal(plan.spec.series[0].axis, 1);
    assert.equal(plan.spec.series[0].labels, undefined);
    assert.equal(plan.spec.driverOptions.demo.merge, undefined);
    assert.ok(plan.missing.includes('axes:y2') && plan.missing.includes('sync'));
    assert.equal(spec.cursor, 'multi', 'the input spec is never mutated');
});

test('legend values degrade to a plain legend on drivers without legend:values', () => {
    const spec = normalizeSpec({ type: 'line', series: [{ key: 'v', name: 'V' }], legendValues: true });
    const plan = negotiate(spec, ['type:line', 'cursor', 'zoom', 'legend'], 'demo');

    assert.ok(plan.missing.includes('legend:values'));
    assert.equal(plan.spec.legend, true);
    assert.equal(plan.spec.legendValues, undefined);
    assert.equal(negotiate(spec, ['type:line', 'cursor', 'zoom', 'legend', 'legend:values'], 'demo').spec.legendValues, true);
    assert.equal(parseSpec({ chartLegendValues: 'true' }).legendValues, true);
    assert.equal(parseSpec({ chartLegendValues: 'true', chartLegend: 'false' }).legendValues, false);
});

test('negotiate reports an unsupported chart type as fatal instead of drawing a wrong chart', () => {
    const plan = negotiate(normalizeSpec({ type: 'gantt' }), ['type:line'], 'demo');

    assert.equal(plan.fatal, 'type:gantt');
});

test('adaptController rejects incomplete controllers and fills safe optional defaults', async () => {
    assert.throws(() => adaptController({ dispose() {} }, 'demo'), /缺少必要方法：range、applyRange、setRows、hasData/);
    assert.throws(() => adaptController(null, 'demo'), /必須回傳 controller/);

    const calls = [];
    const controller = adaptController({
        range: () => null, applyRange() {}, hasData: () => true, dispose() {},
        setRows: (rows) => calls.push(rows.length),
    }, 'demo', [{ a: 1 }]);

    controller.appendRows([{ a: 2 }, { a: 3 }], 2);
    assert.deepEqual(calls, [2]);
    assert.equal(controller.preset('1M'), false);
    await assert.rejects(controller.exportAs('png'), /不支援匯出 png/);
});

test('the memory driver passes the full driver contract', async () => {
    const report = await runDriverContract(memory, { makeElement: () => fakeChartElement() });

    assert.deepEqual(report.failures, []);
    assert.ok(report.passed >= 10);
});

test('the contract suite catches a driver that breaks the rules', async () => {
    const broken = {
        ...memory,
        name: 'broken',
        load: async () => ({
            mount: async () => ({ range: () => ({ start: 5, end: 9 }), setRows() {}, applyRange() {}, hasData: () => true, dispose() {} }),
        }),
    };
    const report = await runDriverContract(broken, { makeElement: () => fakeChartElement() });
    const names = report.failures.map((item) => item.name);

    assert.ok(names.includes('沒有資料時 hasData() 為 false'));
    assert.ok(names.includes('range() 回傳 null 或 0..1 的 { start, end }'));
});

test('assertChart gives Laravel-fake style assertions over the memory driver', async () => {
    resetMemoryCharts();

    const spec = contractSpec({ driver: 'memory', zoom: { x: true } });
    const { mount } = await memory.load();
    const controller = adaptController(await mount(fakeChartElement(), spec, contractRows, {}), 'memory', contractRows);

    controller.appendRows([{ m: 'Apr', v: 1, w: 1 }]);
    controller.applyRange({ start: 0.2, end: 0.6 });

    assertChart(controller)
        .driver('memory').type('line').series('v').rows(contractRows.length + 1).range(0.2, 0.6)
        .called('applyRange', 1).notCalled('resetZoom').requires('type:line', 'zoom');

    controller.dispose();
    assertChart(mounted.at(-1)).disposed();
    assert.throws(() => assertChart(controller).type('pie'), /pie/);
});

test('driver can be chosen with data-chart-driver and amCharts-only attributes land in driverOptions', () => {
    const spec = parseSpec({ chart: JSON.stringify({ type: 'line', series: [] }), chartDriver: 'chartjs', chartZoomOutButton: 'true' });

    assert.equal(spec.driver, 'chartjs');
    assert.deepEqual(spec.driverOptions, { amcharts: { zoomOutButton: true } });
    assert.equal(parseSpec({ chart: '{}' }).driver, '');
});

test('registerChartDriver never silently overwrites another driver', () => {
    const first = { ...memory, name: 'dup-test' };
    const second = { ...memory, name: 'dup-test' };

    registerChartDriver(first);
    assert.doesNotThrow(() => registerChartDriver(first), 'the same descriptor twice is harmless');
    assert.throws(() => registerChartDriver(second), /已註冊.*replace: true/);
    assert.equal(registerChartDriver(second, { replace: true }).source, second);

    unregisterChartDriver('dup-test');
});

test('waitForChartDriver resolves when a driver is registered later, and times out with a clear error', async () => {
    const late = waitForChartDriver('late-driver', 1000);

    setTimeout(() => registerChartDriver({ ...memory, name: 'late-driver' }), 20);
    assert.equal((await late).name, 'late-driver');
    assert.equal((await waitForChartDriver('late-driver')).name, 'late-driver', 'already registered resolves at once');

    await assert.rejects(waitForChartDriver('never-registered', 30), /找不到驅動 \[never-registered\]/);

    unregisterChartDriver('late-driver');
});
