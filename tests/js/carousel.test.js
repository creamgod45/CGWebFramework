import assert from 'node:assert/strict';
import test from 'node:test';
import { carouselIndex } from '../../resources/js/carouselMath.js';

test('carousel index wraps in both directions when looping', () => {
    assert.equal(carouselIndex(2, 3, 1, true), 0);
    assert.equal(carouselIndex(0, 3, -1, true), 2);
});

test('carousel index clamps at boundaries when looping is disabled', () => {
    assert.equal(carouselIndex(2, 3, 1, false), 2);
    assert.equal(carouselIndex(0, 3, -1, false), 0);
});

test('carousel index normalizes invalid current values', () => {
    assert.equal(carouselIndex(99, 3, 1, false), 1);
    assert.equal(carouselIndex(-1, 3, 0, true), 0);
});

test('carousel index rejects empty collections', () => {
    assert.equal(carouselIndex(0, 0, 1, true), -1);
});
