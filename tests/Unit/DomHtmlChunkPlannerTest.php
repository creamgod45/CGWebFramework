<?php

use App\Support\DomTransport\DomHtmlChunkPlanner;
use App\Support\DomTransport\DomTransportAnalyzer;

/** @param array<string, mixed> $overrides */
function domHtmlChunkPlannerSettings(array $overrides = []): array
{
    return array_replace_recursive([
        'chunks' => [
            'container_attribute' => 'data-dom-chunk-container',
            'item_attribute' => 'data-dom-chunk-item',
            'max_packet_bytes' => 32_768,
            'hard_packet_bytes' => 65_536,
            'max_packet_elements' => 800,
            'items_per_packet' => 25,
            'max_packets' => 100,
        ],
        'hard_limits' => [
            'max_source_bytes' => 100_000,
            'max_elements' => 5_000,
            'max_nodes' => 8_000,
        ],
    ], $overrides);
}

function markedChunkHtml(): string
{
    return '<section data-dom-chunk-container="stock">'
        .'<article data-dom-chunk-item data-key="a"><span>Alpha</span></article>'
        .'<article data-dom-chunk-item data-key="b"><span>Beta</span></article>'
        .'<article data-dom-chunk-item data-key="c"><span>Gamma</span></article>'
        .'</section>';
}

it('greedily groups complete items while preserving document order', function () {
    $planner = new DomHtmlChunkPlanner(new DomTransportAnalyzer, domHtmlChunkPlannerSettings([
        'chunks' => ['items_per_packet' => 2],
    ]));

    $plan = $planner->plan(markedChunkHtml());
    $packets = $plan['containers'][0]['packets'];

    expect($plan['packet_count'])->toBe(2)
        ->and($packets[0]['item_count'])->toBe(2)
        ->and($packets[0]['first_item'])->toBe(0)
        ->and($packets[0]['html'])->toContain('data-key="a"', 'data-key="b"')
        ->and($packets[0]['html'])->not->toContain('data-key="c"')
        ->and($packets[1]['first_item'])->toBe(2)
        ->and($packets[1]['html'])->toContain('data-key="c"');
});

it('uses target bytes as a soft boundary but enforces hard packet bytes', function () {
    $softPlanner = new DomHtmlChunkPlanner(new DomTransportAnalyzer, domHtmlChunkPlannerSettings([
        'chunks' => [
            'max_packet_bytes' => 1,
            'hard_packet_bytes' => 1_000,
        ],
    ]));

    expect($softPlanner->plan(markedChunkHtml())['packet_count'])->toBe(3);

    $hardPlanner = new DomHtmlChunkPlanner(new DomTransportAnalyzer, domHtmlChunkPlannerSettings([
        'chunks' => [
            'max_packet_bytes' => 10,
            'hard_packet_bytes' => 40,
        ],
    ]));

    expect(fn () => $hardPlanner->plan(markedChunkHtml()))
        ->toThrow(DomainException::class, 'exceeds hard packet bytes');
});

it('fails closed when a container has unmarked business elements', function () {
    $planner = new DomHtmlChunkPlanner(new DomTransportAnalyzer, domHtmlChunkPlannerSettings());

    expect(fn () => $planner->plan(
        '<section data-dom-chunk-container="stock"><h2>Heading</h2><article data-dom-chunk-item>Item</article></section>',
    ))->toThrow(DomainException::class, 'only marked item elements');
});

it('rejects plans exceeding packet count', function () {
    $planner = new DomHtmlChunkPlanner(new DomTransportAnalyzer, domHtmlChunkPlannerSettings([
        'chunks' => [
            'items_per_packet' => 1,
            'max_packets' => 2,
        ],
    ]));

    expect(fn () => $planner->plan(markedChunkHtml()))
        ->toThrow(DomainException::class, 'packet count limit');
});

it('rejects source hard limits and missing explicit boundaries', function () {
    $sourceLimited = new DomHtmlChunkPlanner(new DomTransportAnalyzer, domHtmlChunkPlannerSettings([
        'hard_limits' => ['max_source_bytes' => 20],
    ]));

    expect(fn () => $sourceLimited->plan(markedChunkHtml()))
        ->toThrow(DomainException::class, 'max_source_bytes');

    $planner = new DomHtmlChunkPlanner(new DomTransportAnalyzer, domHtmlChunkPlannerSettings());

    expect(fn () => $planner->plan('<article data-dom-chunk-item>Item</article>'))
        ->toThrow(DomainException::class, 'No explicit DOM chunk container');
});
