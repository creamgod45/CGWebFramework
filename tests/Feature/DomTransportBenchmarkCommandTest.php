<?php

use App\Models\User;
use App\Support\DomTransport\DomTransport;
use App\Support\DomTransport\DomTransportBenchmark;
use App\Support\DomTransport\DomTransportDecision;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('resolves the loop wrapper with safe disabled defaults', function () {
    $result = app(DomTransport::class)->prepare('<div>Stock</div>');

    expect($result->decision)->toBe(DomTransportDecision::Passthrough)
        ->and($result)->toHaveCount(1)
        ->and($result->packets[0]['encoding'])->toBe('identity');
});

it('runs one offline matrix case without brotli or network requests', function () {
    $this->artisan('benchmark:dom-transport', [
        '--case' => ['1k'],
        '--iterations' => 1,
        '--no-brotli' => true,
        '--json' => true,
    ])
        ->expectsOutputToContain('dict-msgpack')
        ->assertSuccessful();

    $rows = collect(app(DomTransportBenchmark::class)->run(['1k'], 1, false));

    expect($rows->where('compression', 'gzip-6'))->not->toBeEmpty();
});

it('summarizes fastest and smallest formats', function () {
    $this->artisan('benchmark:dom-transport', [
        '--case' => ['1k'],
        '--iterations' => 1,
        '--no-brotli' => true,
        '--summary' => true,
    ])
        ->expectsOutputToContain('fastest format')
        ->assertSuccessful();
});

it('serves a manual local browser benchmark without auto running it', function () {
    $this->withoutVite();

    $response = $this
        ->actingAs(User::factory()->create())
        ->get(route('test.dom-transport-benchmark', ['case' => '1k']));

    $response->assertSee('Run all formats');
    $response->assertSee('Live DOM sandbox');
    $response->assertSee('1mb-warehouse');
    $response->assertSee('data-benchmark-format="chunk-progressive"', false);
    $response->assertSee('Payload bytes');
    $response->assertSee('尚未執行');
    $response->assertSee('dom-benchmark-payloads', false);
    $response->assertSee('data-dom-transport-policy', false);
    $response->assertSee('passthrough');
});

it('requires authentication for the browser benchmark', function () {
    $this->get(route('test.dom-transport-benchmark'))
        ->assertRedirect(route('login'));
});

it('rejects an unknown browser benchmark case', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('test.dom-transport-benchmark', ['case' => 'unknown']))
        ->assertNotFound();
});
