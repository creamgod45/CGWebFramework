import assert from 'node:assert/strict';
import test from 'node:test';
import { exportBackground, standaloneDocument, standaloneSpec } from '../../resources/js/chart/drivers/amcharts/standaloneDocument.js';
import { negotiate } from '../../resources/js/chart/driver.js';
import { normalizeSpec } from '../../resources/js/chart/spec.js';

const spec = {
    type: 'line',
    series: [{ key: 'v', name: 'V' }],
    time: { ranges: ['1M', 'all'] },
    export: { formats: ['html'], filename: 'sales' },
    source: 'load', refresh: 5, sync: 'g', hook: 'h',
};

function payloadOf(html) {
    return JSON.parse(html.match(/<script type="application\/json" data-chart-payload>([\s\S]*?)<\/script>/)[1]);
}

test('standalone spec drops everything that only works on the original page', () => {
    const next = standaloneSpec(spec);

    ['export', 'source', 'refresh', 'sync', 'hook'].forEach((key) => assert.equal(key in next, false, key));
    assert.deepEqual(next.series, spec.series);
    assert.equal('export' in spec, true, '不能改到傳入的規格');
});

test('standalone document embeds spec, rows and the engine script', () => {
    const rows = [{ d: 1, v: 2 }];
    const html = standaloneDocument({ spec, rows, script: 'window.__ok = 1;', title: '銷售', readout: true });

    assert.match(html, /^<!DOCTYPE html>/);
    assert.match(html, /<title>銷售<\/title>/);
    assert.match(html, /<script>window.__ok = 1;<\/script>/);
    assert.match(html, /data-chart-readout/);
    assert.match(html, /data-chart-range="1M">1M<\/button><button type="button" data-chart-range="all">全部<\/button>/);
    assert.deepEqual(payloadOf(html), { spec: standaloneSpec(spec), rows });
    assert.doesNotMatch(html, /(src|href)="https?:/, '單檔必須能離線打開');
});

test('data and script cannot break out of their <script> tags', () => {
    const rows = [{ name: '</script><img src=x onerror=alert(1)>', note: 'a b' }];
    const html = standaloneDocument({ spec, rows, script: 'const s = "</script>";', title: '<b>x</b>' });

    assert.equal(html.match(/<\/script>/g).length, 2, '只能有 payload 與引擎兩個結束標籤');
    assert.match(html, /<title>&lt;b&gt;x&lt;\/b&gt;<\/title>/);
    assert.deepEqual(payloadOf(html).rows, rows);
});

test('height and background only accept safe values', () => {
    assert.match(standaloneDocument({ spec, rows: [], script: '', height: '30rem' }), /height: 30rem;/);
    assert.match(standaloneDocument({ spec, rows: [], script: '', height: '1px;} body{x' }), /height: 420px;/);
    assert.equal(exportBackground({ style: { background: '#0f172a' } }), '#0f172a');
    assert.equal(exportBackground({ style: { background: 'url(x)' } }), '#ffffff');
});

test('html export is a known format and drivers without export:html drop it', () => {
    const normalized = normalizeSpec({ type: 'line', export: { formats: ['png', 'html'] } });

    assert.deepEqual(normalized.export.formats, ['png', 'html']);

    const plan = negotiate(normalized, ['type:line', 'cursor', 'zoom', 'legend', 'export:png'], 'demo');

    assert.deepEqual(plan.spec.export.formats, ['png']);
    assert.ok(plan.missing.includes('export:html'));
});
