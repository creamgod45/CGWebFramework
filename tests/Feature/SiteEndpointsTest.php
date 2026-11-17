<?php

use App\Support\SiteEndpoints;

it('derives a stable prefix per key', function () {
    expect(SiteEndpoints::prefix('key-a'))->toBe(SiteEndpoints::prefix('key-a'))
        ->and(SiteEndpoints::prefix('key-a'))->not->toBe(SiteEndpoints::prefix('key-b'))
        ->and(SiteEndpoints::metaName('key-a'))->not->toBe(SiteEndpoints::prefix('key-a'))
        ->and(SiteEndpoints::prefix('key-a'))->toMatch('/^[0-9a-f]{16}$/');
});

it('serves the endpoints under the site prefix only', function () {
    $prefix = SiteEndpoints::prefix();

    expect(route('renderBlade', absolute: false))->toBe("/{$prefix}/render")
        ->and(route('renderBlade.token', absolute: false))->toBe("/{$prefix}/render/token")
        ->and(route('linker.call', absolute: false))->toBe("/{$prefix}/linker");

    foreach (['/render-blade', '/render-blade/token', '/linker/call', '/deadbeefdeadbeef/render', '/deadbeefdeadbeef/linker'] as $path) {
        $this->postJson($path)->assertNotFound();
    }
});

it('publishes one json meta with short codes', function () {
    $payload = json_decode(SiteEndpoints::metaPayload(), true);

    expect($payload)->toBe([
        'r' => route('renderBlade'),
        't' => route('renderBlade.token'),
        'l' => route('linker.call'),
    ]);
});
