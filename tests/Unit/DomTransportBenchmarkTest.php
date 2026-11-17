<?php

use App\Support\DomTransport\DomTransportBenchmark;
use App\Support\DomTransport\DomTransportCodec;

it('generates deterministic non-repeating one megabyte warehouse data', function () {
    $benchmark = new DomTransportBenchmark(new DomTransportCodec);

    $html = $benchmark->htmlForCase('1mb-warehouse');

    expect(strlen($html))->toBeGreaterThanOrEqual(1_048_576)
        ->and(strlen($html))->toBeLessThan(1_050_000)
        ->and($html)->toContain('transfer-1-SKU-00000001-', 'transfer-2-SKU-00000002-')
        ->and(substr_count($html, 'data-key="transfer-'))->toBeGreaterThan(1_000);
});

it('lists large cases without generating their payloads', function () {
    $benchmark = new DomTransportBenchmark(new DomTransportCodec);

    expect($benchmark->caseNames())
        ->toContain('1mb-warehouse', '5mb-warehouse', '10mb-warehouse');
});

it('reports browser payload sizes and chunk count', function () {
    $benchmark = new DomTransportBenchmark(new DomTransportCodec);

    $payloads = $benchmark->browserPayloads('<div class="row"><span>Stock</span></div>');

    expect($payloads['sourceBytes'])->toBe(41)
        ->and($payloads['payloadBytes'])->toHaveKeys([
            'raw-html',
            'minified-html',
            'flat-json',
            'flat-msgpack',
            'dict-msgpack',
            'chunk-msgpack',
            'chunk-progressive',
        ])
        ->and($payloads['payloadBytes']['chunk-progressive'])->toBe($payloads['payloadBytes']['chunk-msgpack'])
        ->and($payloads['chunkCount'])->toBeInt();
});

it('rejects an unknown corpus case', function () {
    $benchmark = new DomTransportBenchmark(new DomTransportCodec);

    expect(fn () => $benchmark->htmlForCase('unknown'))
        ->toThrow(RuntimeException::class, 'Unknown benchmark case: unknown');
});
