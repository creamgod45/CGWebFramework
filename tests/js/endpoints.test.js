import assert from 'node:assert/strict';
import test from 'node:test';

let htmlName = 'm-x';
const metas = {};

globalThis.document = {
    documentElement: { getAttribute: () => htmlName },
    querySelector(selector) {
        const name = selector.match(/meta\[name="([^"]+)"\]/)?.[1];

        return name && metas[name] !== undefined ? { getAttribute: () => metas[name] } : null;
    },
};

const { endpoint, resetEndpoints } = await import('../../resources/js/endpoints.js');

test.beforeEach(() => resetEndpoints());

test('reads urls from the merged meta', () => {
    metas['m-x'] = JSON.stringify({ r: '/p/render', t: '/p/render/token', l: '/p/linker' });

    assert.equal(endpoint('render'), '/p/render');
    assert.equal(endpoint('renderToken'), '/p/render/token');
    assert.equal(endpoint('linker'), '/p/linker');
});

test('missing or malformed config throws, never falls back', () => {
    delete metas['m-x'];
    assert.throws(() => endpoint('render'), /缺失/);

    resetEndpoints();
    metas['m-x'] = '{not json';
    assert.throws(() => endpoint('render'), /格式錯誤/);

    resetEndpoints();
    metas['m-x'] = JSON.stringify({ r: '/p/render' });
    assert.throws(() => endpoint('linker'), /缺少/);

    resetEndpoints();
    htmlName = null;
    assert.throws(() => endpoint('render'), /data-cg-endpoints/);
    htmlName = 'm-x';
});
