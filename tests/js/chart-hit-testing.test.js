import assert from 'node:assert/strict';
import test from 'node:test';
import {
    NOISE_TOLERANCE, canvasReadbackIsNoisy, nearestColorKey, parseColorKey, resetNoiseDetection, tolerateCanvasNoise,
} from '../../resources/js/chart/drivers/amcharts/hitTesting.js';

/** 與 amCharts CanvasRenderer 的 distributeId 相同（位元交錯到 R/G/B 高位）。 */
function distributeId(id) {
    const rgb = [0, 0, 0];

    for (let i = 0; i < 24; i++) {
        rgb[i % 3] <<= 1;
        rgb[i % 3] |= id & 0x01;
        id >>= 1;
    }

    return [rgb[0], rgb[1], rgb[2]];
}

const key = ([r, g, b]) => `rgba(${r}, ${g}, ${b}, 1)`;

test('amCharts hit colours stay far apart, so a small tolerance can never pick the wrong object', () => {
    const colors = Array.from({ length: 4096 }, (_, index) => distributeId(index + 1));

    for (let a = 0; a < 512; a++) {
        for (let b = a + 1; b < colors.length; b++) {
            const gap = Math.max(...[0, 1, 2].map((channel) => Math.abs(colors[a][channel] - colors[b][channel])));

            assert.ok(gap > NOISE_TOLERANCE * 2, `ids ${a + 1} and ${b + 1} are only ${gap} apart`);
        }
    }
});

test('parseColorKey reads the amCharts colour-map key format', () => {
    assert.deepEqual(parseColorKey('rgba(0, 128, 64, 1)'), [0, 128, 64]);
    assert.equal(parseColorKey('nope'), null);
});

test('nearestColorKey snaps noisy reads to the registered colour and ignores the background', () => {
    const keys = [1, 2, 3, 4, 5].map((id) => key(distributeId(id)));

    const target = keys[2];
    const [r, g, b] = parseColorKey(target);

    assert.equal(nearestColorKey([r + 1, g, Math.max(0, b - 1)], keys), target);
    assert.equal(nearestColorKey([129, 1, 0], keys), key([128, 0, 0]));
    assert.equal(nearestColorKey([1, 0, 2], keys), null, 'black background with noise is not a hit');
    assert.equal(nearestColorKey([100, 100, 100], keys), null, 'far colours are not hits');
});

test('tolerateCanvasNoise keeps exact hits, falls back to the nearest colour, and respects amCharts preconditions', () => {
    const legend = { name: 'legend' };
    const layer = { contains: (node) => node === 'canvas' };
    let pixel = [0, 129, 129, 255];
    const renderer = {
        _colorMap: { [key([0, 128, 128])]: legend },
        _layerDom: layer,
        _ghostLayer: { getImageData: () => ({ data: pixel }), getImageArray: () => pixel },
        _getHitTarget(point, bbox, target) {
            if (!target || !layer.contains(target)) return undefined;

            return this._colorMap[key(pixel.slice(0, 3))];
        },
        getObjectAtPoint() { return this._colorMap[key(pixel.slice(0, 3))]; },
    };
    const bbox = { left: 0, top: 0, right: 100, bottom: 100, width: 100, height: 100 };

    assert.equal(renderer._getHitTarget({ x: 5, y: 5 }, bbox, 'canvas'), undefined, 'without the patch the noisy read misses');
    assert.equal(tolerateCanvasNoise(renderer, { force: true }), true);
    assert.equal(renderer._getHitTarget({ x: 5, y: 5 }, bbox, 'canvas'), legend);
    assert.equal(renderer.getObjectAtPoint({ x: 5, y: 5 }), legend);
    assert.equal(renderer._getHitTarget({ x: 500, y: 5 }, bbox, 'canvas'), undefined, 'outside the chart');
    assert.equal(renderer._getHitTarget({ x: 5, y: 5 }, bbox, 'other-element'), undefined, 'event target outside the canvas layer');

    pixel = [0, 128, 128, 255];
    assert.equal(renderer._getHitTarget({ x: 5, y: 5 }, bbox, 'canvas'), legend, 'exact hits still go through amCharts');
    assert.equal(tolerateCanvasNoise(renderer, { force: true }), true, 'patching twice is a no-op');
});

test('tolerateCanvasNoise leaves amCharts untouched when the browser reads canvases exactly or internals changed', () => {
    resetNoiseDetection(false);

    const renderer = {
        _colorMap: {}, _layerDom: { contains: () => true },
        _ghostLayer: { getImageData() {}, getImageArray() {} },
        _getHitTarget() {}, getObjectAtPoint() {},
    };
    const original = renderer._getHitTarget;

    assert.equal(tolerateCanvasNoise(renderer), false);
    assert.equal(renderer._getHitTarget, original);
    assert.equal(tolerateCanvasNoise({}, { force: true }), false, 'unknown amCharts internals: do nothing');
    assert.equal(canvasReadbackIsNoisy(), false);

    resetNoiseDetection();
});
