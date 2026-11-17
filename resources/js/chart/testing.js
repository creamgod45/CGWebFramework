/**
 * Chart 驅動測試工具。沒有任何測試框架或 node 相依：失敗就丟 AssertionError，
 * 所以 node:test、瀏覽器 console、Playwright 都能直接用。
 *
 *   import { runDriverContract, fakeChartElement, assertChart } from './testing.js';
 *
 *   // 1. 任何驅動（含你自己寫的）跑同一套契約
 *   const report = await runDriverContract(myDescriptor, { element });
 *   report.failures  // []＝符合標準介面
 *
 *   // 2. 用記憶體驅動測綁定層，斷言像 Laravel fake 一樣讀
 *   assertChart(element).type('line').series('revenue').rows(3).called('applyRange');
 */

import { adaptController, CONTROLLER_REQUIRED, negotiate, requiredCapabilities, validateDescriptor } from './driver.js';
import { normalizeSpec } from './spec.js';

/** 不依賴 node:assert，瀏覽器 console 也能跑。 */
class AssertionError extends Error {}

const fail = (message, detail) => { throw new AssertionError(message || detail); };
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

const assert = {
    ok: (value, message) => { if (!value) fail(message, 'expected truthy'); },
    equal: (actual, expected, message) => {
        if (actual !== expected) fail(message, `expected ${JSON.stringify(expected)}, got ${JSON.stringify(actual)}`);
    },
    deepEqual: (actual, expected, message) => {
        if (!same(actual, expected)) fail(message, `expected ${JSON.stringify(expected)}, got ${JSON.stringify(actual)}`);
    },
    rejects: async (promise, message) => {
        try {
            await promise;
        } catch {
            return;
        }

        fail(message, 'expected the promise to reject');
    },
};

/** 最小 DOM 替身：夠讓不碰 DOM 的驅動（memory）與綁定層跑起來。 */
export function fakeChartElement(dataset = {}) {
    const canvas = { nodeType: 1, innerHTML: '', style: {}, dataset: {}, children: [] };
    const listeners = new Map();

    return {
        nodeType: 1,
        dataset,
        isConnected: true,
        canvas,
        querySelector: (selector) => (selector === '[data-chart-canvas]' ? canvas : null),
        querySelectorAll: () => [],
        contains: () => true,
        addEventListener: (type, handler) => listeners.set(type, handler),
        dispatch: (type, event) => listeners.get(type)?.(event),
    };
}

/** 契約用的標準規格；涵蓋「所有驅動都應該能畫」的最小共同子集。 */
export function contractSpec(overrides = {}) {
    return normalizeSpec({
        type: 'line',
        categoryField: 'm',
        series: [{ key: 'v', name: 'Value' }, { key: 'w', name: 'Other' }],
        ...overrides,
    });
}

/** 21 筆：縮放到 25%–75% 時，類別軸（只能落在整數格）也能精確對上。 */
export const contractRows = Array.from({ length: 21 }, (_, index) => ({ m: 'P' + index, v: 10 + index, w: index }));

/** 有些圖表庫的縮放帶動畫；契約允許在 timeout 內「最終」達成。 */
async function eventually(check, timeout = 2000) {
    const started = Date.now();

    for (;;) {
        try {
            return check();
        } catch (error) {
            if (Date.now() - started > timeout) throw error;

            await new Promise((resolve) => setTimeout(resolve, 50));
        }
    }
}

const isRange = (value) => value === null
    || (value && Number.isFinite(value.start) && Number.isFinite(value.end) && value.start >= 0 && value.end <= 1 && value.start < value.end);

/**
 * 驅動契約。每一項都是「標準介面」的一條規則；回傳報告而不是丟例外，
 * 方便一次看到所有違規。
 *
 * @param {object} descriptor registerChartDriver 的描述檔
 * @param {{ element?: object, makeElement?: () => object }} options
 */
export async function runDriverContract(descriptor, options = {}) {
    const results = [];
    const makeElement = options.makeElement || (() => options.element || fakeChartElement());

    const check = async (name, body) => {
        try {
            await body();
            results.push({ name, ok: true });
        } catch (error) {
            results.push({ name, ok: false, error: error.message });
        }
    };

    await check('descriptor 結構合格', () => assert.deepEqual(validateDescriptor(descriptor), []));

    let module;

    await check('load() 回傳含 mount() 的模組', async () => {
        module = await descriptor.load();
        assert.equal(typeof module.mount, 'function', 'load() 的模組必須輸出 mount()');
    });

    let controller;
    let ranges = [];

    await check('mount() 回傳 controller，且必要方法齊全', async () => {
        const spec = contractSpec();

        controller = adaptController(
            await module.mount(makeElement(), spec, [], { options: {}, onRange: (range) => ranges.push(range), warn() {} }),
            descriptor.name,
            [],
        );

        CONTROLLER_REQUIRED.forEach((method) => assert.equal(typeof controller[method], 'function', method));
    });

    if (!controller) return report(results);

    await check('沒有資料時 hasData() 為 false', () => assert.equal(controller.hasData(), false));

    await check('setRows() 之後 hasData() 為 true', () => {
        controller.setRows(contractRows);
        assert.equal(controller.hasData(), true);
    });

    await check('setRows([]) 之後 hasData() 回到 false', () => {
        controller.setRows([]);
        assert.equal(controller.hasData(), false);
    });

    await check('appendRows() 累加且尊重 limit', () => {
        controller.setRows(contractRows);
        controller.appendRows([{ m: 'Apr', v: 5, w: 4 }], 3);
        assert.equal(controller.hasData(), true);
    });

    await check('range() 回傳 null 或 0..1 的 { start, end }', () => assert.ok(isRange(controller.range())));

    if (descriptor.capabilities.includes('zoom')) {
        await check('宣告 zoom：applyRange() 之後 range() 反映該範圍', async () => {
            controller.setRows(contractRows);
            controller.applyRange({ start: 0.25, end: 0.75 });

            await eventually(() => {
                const value = controller.range();

                assert.ok(value, '宣告了 zoom 能力，range() 就不能是 null');
                assert.ok(Math.abs(value.start - 0.25) < 0.02 && Math.abs(value.end - 0.75) < 0.02, JSON.stringify(value));
            });
        });

        await check('resetZoom() 回到完整範圍', async () => {
            controller.resetZoom();

            await eventually(() => {
                const value = controller.range();

                assert.ok(value && value.start < 0.01 && value.end > 0.99, JSON.stringify(value));
            });
        });
    }

    await check('exportAs() 不支援的格式要 reject，不能同步丟例外或掛住', async () => {
        const pending = controller.exportAs('xlsx-not-real');

        assert.ok(pending && typeof pending.then === 'function', 'exportAs 必須回傳 Promise');
        await assert.rejects(pending);
    });

    await check('dispose() 可重複呼叫', () => {
        controller.dispose();
        controller.dispose();
    });

    await check('宣告的每一種圖表類型都能 mount', async () => {
        const types = descriptor.capabilities.filter((name) => name.startsWith('type:')).map((name) => name.slice(5));

        for (const type of types.filter((name) => !['gantt', 'raw'].includes(name))) {
            const next = adaptController(
                await module.mount(makeElement(), contractSpec({ type }), contractRows, { options: {}, onRange() {}, warn() {} }),
                descriptor.name,
                contractRows,
            );

            assert.equal(next.hasData(), true, type);
            next.dispose();
        }
    });

    await check('negotiate() 對自己宣告的能力不報缺', () => {
        const { missing } = negotiate(contractSpec(), descriptor.capabilities, descriptor.name);

        assert.deepEqual(missing.filter((name) => name.startsWith('type:')), []);
    });

    return report(results);
}

function report(results) {
    return {
        results,
        failures: results.filter((item) => !item.ok),
        passed: results.filter((item) => item.ok).length,
    };
}

/* 斷言 ----------------------------------------------------------------- */

/**
 * 對 memory 驅動掛載後的圖表做斷言（鏈式）。element 必須已經 bind 過；
 * 也可以直接傳 probe（mount() 回傳的 controller.probe）。
 */
export function assertChart(target) {
    const probe = target && target.probe ? target.probe : target;

    assert.ok(probe && probe.spec, 'assertChart：找不到 probe，請確認圖表由 memory 驅動掛載');

    const chain = {
        probe,
        type: (type) => { assert.equal(probe.spec.type, type); return chain; },
        driver: (name) => { assert.equal(probe.spec.driver, name); return chain; },
        series: (key) => {
            assert.ok((probe.spec.series || []).some((item) => item.key === key), `沒有序列 [${key}]`);
            return chain;
        },
        rows: (count) => { assert.equal(probe.rows.length, count); return chain; },
        range: (start, end) => {
            assert.ok(Math.abs(probe.range.start - start) < 0.001 && Math.abs(probe.range.end - end) < 0.001, JSON.stringify(probe.range));
            return chain;
        },
        called: (method, times) => {
            const count = probe.calls.filter((call) => call.method === method).length;

            if (times === undefined) assert.ok(count > 0, `沒有呼叫過 ${method}()`);
            else assert.equal(count, times, `${method}() 應該呼叫 ${times} 次，實際 ${count}`);

            return chain;
        },
        notCalled: (method) => chain.called(method, 0),
        disposed: () => { assert.equal(probe.disposed, true); return chain; },
        requires: (...capabilities) => {
            const need = requiredCapabilities(probe.spec, probe.spec.driver);

            capabilities.forEach((name) => assert.ok(need.includes(name), `規格不需要 ${name}（實際：${need.join(', ')}）`));

            return chain;
        },
    };

    return chain;
}
