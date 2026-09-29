<?php

use App\Support\DomTransport\DomHtmlChunkPlanner;
use App\Support\DomTransport\DomTransport;
use App\Support\DomTransport\DomTransportAnalyzer;
use App\Support\DomTransport\DomTransportCompressor;
use App\Support\DomTransport\DomTransportDecision;
use App\Support\DomTransport\DomTransportPolicy;

/** @param array<string, mixed> $overrides */
function domTransportWrapperSettings(array $overrides = []): array
{
    return array_replace_recursive([
        'enabled' => true,
        'compression' => [
            'dynamic' => 'gzip',
            'gzip_level' => 6,
            'min_bytes' => 1,
        ],
        'inline' => [
            'max_bytes' => 10_000,
            'max_elements' => 100,
            'max_nodes' => 200,
            'max_depth' => 20,
        ],
        'chunks' => [
            'container_attribute' => 'data-dom-chunk-container',
            'item_attribute' => 'data-dom-chunk-item',
            'max_packet_bytes' => 32_768,
            'hard_packet_bytes' => 65_536,
            'max_packet_elements' => 800,
            'items_per_packet' => 1,
            'max_packets' => 100,
        ],
        'algorithm' => ['name' => 'explicit-boundary-greedy-v1'],
        'hard_limits' => [
            'max_source_bytes' => 100_000,
            'max_elements' => 5_000,
            'max_nodes' => 8_000,
        ],
    ], $overrides);
}

/** @param array<string, mixed> $settings */
function makeDomTransport(array $settings): DomTransport
{
    $analyzer = new DomTransportAnalyzer;

    return new DomTransport(
        new DomTransportPolicy($analyzer, $settings),
        new DomHtmlChunkPlanner($analyzer, $settings),
        new DomTransportCompressor($settings),
        $settings,
    );
}

it('returns untouched identity HTML while experiment is disabled', function () {
    $html = '  <div> Stock </div>  ';
    $result = makeDomTransport(domTransportWrapperSettings(['enabled' => false]))->prepare($html);

    expect($result->decision)->toBe(DomTransportDecision::Passthrough)
        ->and($result)->toHaveCount(1)
        ->and($result->packets[0]['encoding'])->toBe('identity')
        ->and($result->packets[0]['payload'])->toBe($html);
});

it('minifies and compresses inline HTML', function () {
    $html = "\n".str_repeat('<div   class="stock">Stock</div>', 30)."\n";
    $minified = str_repeat('<div class="stock">Stock</div>', 30);
    $result = makeDomTransport(domTransportWrapperSettings())->prepare($html);
    $packet = $result->packets[0];

    expect($result->decision)->toBe(DomTransportDecision::InlineHtml)
        ->and($packet['encoding'])->toBe('gzip')
        ->and(gzdecode($packet['payload']))->toBe($minified)
        ->and($packet['payload_bytes'])->toBeLessThan($packet['source_bytes']);
});

it('provides ordered compressed packets through foreach', function () {
    $settings = domTransportWrapperSettings([
        'compression' => ['min_bytes' => 10_000],
        'inline' => ['max_bytes' => 1],
    ]);
    $html = '<section data-dom-chunk-container="stock">'
        .'<article data-dom-chunk-item data-key="a">Alpha</article>'
        .'<article data-dom-chunk-item data-key="b">Beta</article>'
        .'</section>';
    $result = makeDomTransport($settings)->prepare($html);
    $seen = [];

    foreach ($result as $packet) {
        $seen[] = [$packet['container_id'], $packet['first_item'], $packet['payload']];
    }

    expect($result->decision)->toBe(DomTransportDecision::MarkedChunks)
        ->and($result)->toHaveCount(2)
        ->and($seen[0][0])->toBe('stock')
        ->and($seen[0][1])->toBe(0)
        ->and($seen[0][2])->toContain('data-key="a"')
        ->and($seen[1][1])->toBe(1)
        ->and($seen[1][2])->toContain('data-key="b"');
});

it('returns no packets when virtualization is required', function () {
    $result = makeDomTransport(domTransportWrapperSettings([
        'inline' => ['max_bytes' => 1],
    ]))->prepare('<div>Large unmarked result</div>');

    expect($result->decision)->toBe(DomTransportDecision::VirtualizationRequired)
        ->and($result->canTransmit())->toBeFalse()
        ->and($result)->toHaveCount(0);
});

it('rejects unsupported dynamic compression settings', function () {
    $compressor = new DomTransportCompressor(domTransportWrapperSettings([
        'compression' => ['dynamic' => 'brotli'],
    ]));

    expect(fn () => $compressor->compress(str_repeat('x', 100)))
        ->toThrow(InvalidArgumentException::class, 'Unsupported dynamic DOM compression');
});

it('keeps identity encoding when gzip would make a packet larger', function () {
    $compressor = new DomTransportCompressor(domTransportWrapperSettings());

    $compressed = $compressor->compress('x');

    expect($compressed['encoding'])->toBe('identity')
        ->and($compressed['payload'])->toBe('x')
        ->and($compressed['payload_bytes'])->toBe(1);
});
