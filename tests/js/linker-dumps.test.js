import assert from 'node:assert/strict';
import test from 'node:test';

import {
    buildSrcdoc,
    describeCall,
    escapeHtml,
    extractDebug,
    presentDumps,
} from '../../resources/js/linker/dumps.js';
import { normalizeLinkerResponse } from '../../resources/js/linker/transport.js';

const sample = {
    ok: true,
    data: {},
    pipeline: [],
    debug: {
        head: '<style>.sf-dump{}</style><script>Sfdump = window.Sfdump || function(){}</script>',
        dumps: [
            { html: '<pre class=sf-dump id=sf-dump-1>1</pre>', text: '1', source: 'app/X.php:3', label: null },
            { html: '<pre class=sf-dump id=sf-dump-2>2</pre>', text: '2', source: null, label: 'total' },
        ],
        dropped: 0,
    },
};

function silentLogger() {
    const lines = [];

    return {
        lines,
        groupCollapsed: (line) => lines.push(['group', line]),
        groupEnd: () => lines.push(['end']),
        log: (line) => lines.push(['log', line]),
        warn: (...args) => lines.push(['warn', ...args]),
    };
}

test('extractDebug returns null for payloads without dumps', () => {
    assert.equal(extractDebug(null), null);
    assert.equal(extractDebug({ ok: true }), null);
    assert.equal(extractDebug({ debug: 'nope' }), null);
    assert.equal(extractDebug({ debug: { dumps: 'nope' } }), null);
    assert.equal(extractDebug({ debug: { dumps: [] } }), null);
    assert.equal(extractDebug({ debug: { dumps: [null, 3, {}] } }), null);
});

test('extractDebug normalizes malformed fields instead of throwing', () => {
    const debug = extractDebug({ debug: { head: 5, dumps: [{ text: 'x', source: 9, label: {} }], dropped: -1 } });

    assert.deepEqual(debug, {
        head: '',
        dumps: [{ html: '', text: 'x', source: null, label: null }],
        dropped: 0,
    });
});

test('buildSrcdoc puts the shared head once and escapes labels and text fallbacks', () => {
    const doc = buildSrcdoc({
        head: sample.debug.head,
        dumps: [
            ...sample.debug.dumps,
            { html: '', text: '<img src=x onerror=alert(1)>', source: null, label: '<b>' },
        ],
        dropped: 3,
    }, 'd1');

    assert.equal(doc.split('Sfdump = window.Sfdump').length - 1, 1);
    assert.match(doc, /<pre class=sf-dump id=sf-dump-1>1<\/pre>/);
    assert.match(doc, /&lt;img src=x onerror=alert\(1\)&gt;/);
    assert.match(doc, /<div class="cg-label">&lt;b&gt;<\/div>/);
    assert.match(doc, /另有 3 筆/);
    assert.match(doc, /cgLinkerDump:id/);
});

test('escapeHtml covers attribute and element breakouts', () => {
    assert.equal(escapeHtml('<a href="x">&</a>'), '&lt;a href=&quot;x&quot;&gt;&amp;&lt;/a&gt;');
});

test('describeCall marks dd() halts', () => {
    assert.match(describeCall({ kind: 'debug' }, { alias: 'budget', method: 'create' }), /^budget\.create · .+ · dd\(\) 中斷$/);
    assert.doesNotMatch(describeCall({ ok: true }, {}), /dd\(\)/);
});

test('presentDumps does nothing when debug mode is off', () => {
    const logger = silentLogger();

    assert.equal(presentDumps(sample, {}, { debugEnabled: false, doc: null, logger }), false);
    assert.deepEqual(logger.lines, []);
});

test('presentDumps logs text dumps even without a DOM', () => {
    const logger = silentLogger();

    assert.equal(presentDumps(sample, { alias: 'budget', method: 'create' }, { debugEnabled: true, doc: null, logger }), true);
    assert.deepEqual(logger.lines.filter(([kind]) => kind === 'log').map(([, line]) => line), [
        '1 (app/X.php:3)',
        'total: 2',
    ]);
});

test('presentDumps swallows DOM failures and only warns', () => {
    const logger = silentLogger();
    const brokenDoc = {
        body: {},
        createElement() {
            throw new Error('boom');
        },
        getElementById() {
            return null;
        },
    };

    assert.equal(presentDumps(sample, {}, { debugEnabled: true, doc: brokenDoc, logger }), false);
    assert.equal(logger.lines.at(-1)[0], 'warn');
});

function jsonResponse(status, body) {
    return {
        status,
        ok: status >= 200 && status < 300,
        json: async () => body,
    };
}

test('normalizeLinkerResponse keeps debug on classified failures', async () => {
    const result = await normalizeLinkerResponse(jsonResponse(500, { message: 'Server Error', debug: sample.debug }));

    assert.equal(result.kind, 'fatal');
    assert.equal(result.debug, sample.debug);
});

test('normalizeLinkerResponse passes debug halts through untouched', async () => {
    const payload = { ok: false, kind: 'debug', message: 'dd', data: {}, pipeline: [], errors: {}, debug: sample.debug };
    const result = await normalizeLinkerResponse(jsonResponse(200, payload));

    assert.equal(result, payload);
});
