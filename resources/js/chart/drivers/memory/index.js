import manifest from './driver.json' with { type: 'json' };

/**
 * 記憶體驅動（測試替身）：不畫任何東西，只記錄收到什麼。
 * 用來在 node／單元測試裡驗證綁定層、也當作「最小驅動」的寫法範例。
 */
export const mounted = [];

export function resetMemoryCharts() {
    mounted.length = 0;
}

export async function mount(element, spec, rows, ctx = {}) {
    let current = Array.isArray(rows) ? rows : [];
    let range = { start: 0, end: 1 };
    let disposed = false;
    const calls = [];
    const record = (method, ...args) => calls.push({ method, args });

    const probe = {
        element,
        spec,
        ctx,
        calls,
        get rows() { return current; },
        get range() { return range; },
        get disposed() { return disposed; },
    };

    mounted.push(probe);

    const setRange = (next) => {
        range = { start: next.start, end: next.end };
        ctx.onRange?.(range);
    };

    return {
        probe,
        range: () => (spec.zoom && (spec.zoom.x || spec.zoom.y) ? { ...range } : null),
        applyRange(next) { record('applyRange', next); range = { start: next.start, end: next.end }; },
        setRows(next) { record('setRows', next); current = next; },
        appendRows(extra, limit = 0) {
            record('appendRows', extra, limit);
            current = limit > 0 ? current.concat(extra).slice(-limit) : current.concat(extra);
        },
        hasData: () => current.some((row) => (spec.series || []).some((item) => Number.isFinite(Number(row[item.key])))),
        preset(name) { record('preset', name); setRange({ start: 0.5, end: 1 }); return true; },
        resetZoom() { record('resetZoom'); setRange({ start: 0, end: 1 }); },
        granularity(unit) { record('granularity', unit); },
        async exportAs(format) {
            record('exportAs', format);

            if (!['csv', 'json'].includes(format)) throw new Error('memory 驅動只支援 csv／json');

            return format === 'json' ? JSON.stringify(current) : current.map((row) => Object.values(row).join(',')).join('\n');
        },
        dispose() { record('dispose'); disposed = true; },
    };
}

export default {
    ...manifest,
    load: async () => ({ mount }),
};
