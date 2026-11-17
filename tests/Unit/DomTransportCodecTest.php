<?php

use App\Support\DomTransport\DomTransportCodec;
use App\Support\DomTransport\DomTransportDictionary;

it('uses compact dictionary ids and falls back to literal names', function () {
    $dictionary = DomTransportDictionary::load();

    expect(count($dictionary->tags))->toBeLessThan(128)
        ->and(count($dictionary->attributes))->toBeLessThan(128)
        ->and($dictionary->tagToken('div'))->toBeInt()
        ->and($dictionary->tagToken('lineargradient'))->toBe($dictionary->tagToken('linearGradient'))
        ->and($dictionary->tagToken('custom-element'))->toBe('custom-element')
        ->and($dictionary->attributeToken('class'))->toBeInt()
        ->and($dictionary->attributeToken('data-custom'))->toBe('data-custom');
});

it('restores canonical svg tokens lost by the html parser', function () {
    $codec = new DomTransportCodec;
    $dictionary = DomTransportDictionary::load();
    $flat = $codec->flat('<svg viewBox="0 0 10 10"><linearGradient gradientUnits="userSpaceOnUse"></linearGradient></svg>');

    expect($flat)->toContain(
        $dictionary->tagToken('linearGradient'),
        $dictionary->attributeToken('viewBox'),
        $dictionary->attributeToken('gradientUnits'),
    );
});

it('carries svg namespace across a chunk boundary', function () {
    $codec = new DomTransportCodec;
    $payload = $codec->chunked(
        '<svg viewBox="0 0 10 10"><linearGradient></linearGradient></svg>',
        maxDepth: 1,
    );

    expect($payload['chunks'])->toHaveCount(1)
        ->and($payload['chunks']['c1'][2])->toBe(DomTransportCodec::SVG_NAMESPACE);
});

it('encodes unicode attributes text and comments into valid flat messagepack', function () {
    $codec = new DomTransportCodec;
    $flat = $codec->flat('<section data-custom="值"><!--note--><p class="lead">倉庫 A &amp; B</p></section>');
    $unpacked = $codec->unpack($codec->messagePack($flat));

    expect($codec->isValidFlat($flat))->toBeTrue()
        ->and($unpacked)->toBe($flat)
        ->and($flat)->toContain('data-custom', '值', 'note', '倉庫 A & B');
});

it('makes dictionary messagepack smaller for repeated markup', function () {
    $codec = new DomTransportCodec;
    $html = str_repeat('<div class="row"><input name="sku" value="ABC" required><span class="quantity">12</span></div>', 50);

    $literal = $codec->messagePack($codec->flat($html, false));
    $dictionary = $codec->messagePack($codec->flat($html, true));

    expect(strlen($dictionary))->toBeLessThan(strlen($literal));
});

it('splits deep trees into independently valid chunks', function () {
    $codec = new DomTransportCodec;
    $html = str_repeat('<section class="depth">', 20).'leaf'.str_repeat('</section>', 20);
    $payload = $codec->chunked($html, maxDepth: 4, maxNodes: 6);

    expect($codec->isValidFlat($payload['entry'], true))->toBeTrue()
        ->and($payload['chunks'])->not->toBeEmpty();

    foreach ($payload['chunks'] as $chunk) {
        expect($codec->isValidFlat($chunk, true))->toBeTrue();
    }
});

it('rejects invalid chunk limits and malformed flat payloads', function () {
    $codec = new DomTransportCodec;

    expect($codec->isValidFlat([1, 1, 0, 0]))->toBeFalse()
        ->and(fn () => $codec->chunked('<div></div>', maxDepth: 0))
        ->toThrow(InvalidArgumentException::class);
});
