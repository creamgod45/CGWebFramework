<?php

use App\Support\DomTransport\DomTransportAnalyzer;
use App\Support\DomTransport\DomTransportDecision;
use App\Support\DomTransport\DomTransportPolicy;

/** @param array<string, mixed> $overrides */
function domTransportPolicySettings(array $overrides = []): array
{
    return array_replace_recursive([
        'enabled' => true,
        'inline' => [
            'max_bytes' => 1_000,
            'max_elements' => 100,
            'max_nodes' => 200,
            'max_depth' => 20,
        ],
        'chunks' => [
            'container_attribute' => 'data-dom-chunk-container',
            'item_attribute' => 'data-dom-chunk-item',
        ],
        'hard_limits' => [
            'max_source_bytes' => 10_000,
            'max_elements' => 1_000,
            'max_nodes' => 2_000,
        ],
    ], $overrides);
}

it('counts DOM shape and only direct marked chunk items', function () {
    $metrics = (new DomTransportAnalyzer)->analyze(
        '<section data-dom-chunk-container="stock"><article data-dom-chunk-item><span>One</span></article><aside><i data-dom-chunk-item>Nested marker</i></aside></section>',
    );

    expect($metrics->elements)->toBe(5)
        ->and($metrics->nodes)->toBe(7)
        ->and($metrics->maxDepth)->toBe(4)
        ->and($metrics->chunkContainers)->toBe(1)
        ->and($metrics->chunkItems)->toBe(1);
});

it('keeps existing transport untouched while experiment is disabled', function () {
    $policy = new DomTransportPolicy(
        new DomTransportAnalyzer,
        domTransportPolicySettings(['enabled' => false]),
    );

    expect($policy->evaluate(str_repeat('<div></div>', 500))['decision'])
        ->toBe(DomTransportDecision::Passthrough);
});

it('accepts every inline limit at its exact boundary', function () {
    $analyzer = new DomTransportAnalyzer;
    $html = '<div><span>Stock</span></div>';
    $metrics = $analyzer->analyze($html);
    $policy = new DomTransportPolicy($analyzer, domTransportPolicySettings([
        'inline' => [
            'max_bytes' => $metrics->sourceBytes,
            'max_elements' => $metrics->elements,
            'max_nodes' => $metrics->nodes,
            'max_depth' => $metrics->maxDepth,
        ],
    ]));

    expect($policy->evaluate($html)['decision'])->toBe(DomTransportDecision::InlineHtml);
});

it('requires virtualization when any inline budget is exceeded without markers', function () {
    $analyzer = new DomTransportAnalyzer;
    $html = '<div><span>Stock</span></div>';
    $metrics = $analyzer->analyze($html);
    $limits = [
        'max_bytes' => $metrics->sourceBytes,
        'max_elements' => $metrics->elements,
        'max_nodes' => $metrics->nodes,
        'max_depth' => $metrics->maxDepth,
    ];

    foreach (array_keys($limits) as $limitName) {
        $changed = $limits;
        $changed[$limitName]--;
        $assessment = (new DomTransportPolicy(
            $analyzer,
            domTransportPolicySettings(['inline' => $changed]),
        ))->evaluate($html);

        expect($assessment['decision'])->toBe(DomTransportDecision::VirtualizationRequired)
            ->and($assessment['reasons'])->toContain($limitName);
    }
});

it('selects marked chunks only when direct item boundaries exist', function () {
    $policy = new DomTransportPolicy(new DomTransportAnalyzer, domTransportPolicySettings([
        'inline' => ['max_bytes' => 1],
    ]));
    $html = '<section data-dom-chunk-container="stock"><article data-dom-chunk-item>One</article></section>';

    expect($policy->evaluate($html)['decision'])->toBe(DomTransportDecision::MarkedChunks);
});

it('rejects hard limit violations before considering chunk markers', function () {
    $policy = new DomTransportPolicy(new DomTransportAnalyzer, domTransportPolicySettings([
        'inline' => ['max_bytes' => 1],
        'hard_limits' => ['max_source_bytes' => 20],
    ]));
    $assessment = $policy->evaluate(
        '<section data-dom-chunk-container="stock"><article data-dom-chunk-item>One</article></section>',
    );

    expect($assessment['decision'])->toBe(DomTransportDecision::Rejected)
        ->and($assessment['reasons'])->toContain('max_source_bytes');
});
