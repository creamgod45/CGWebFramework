<?php

use App\Models\InventoryProduct;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\DomTransport\Stream\DomTransportStreamEncoder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/** @return list<array<int, mixed>> */
function decodePosDomStream(string $content): array
{
    $encoder = app(DomTransportStreamEncoder::class);
    $frames = [];
    $offset = 0;

    while ($offset < strlen($content)) {
        $length = unpack('Nlength', substr($content, $offset, 4))['length'];
        $frame = substr($content, $offset, $length + 4);
        $frames[] = $encoder->decode($frame);
        $offset += $length + 4;
    }

    return $frames;
}

it('redirects guests from POS page and stream', function () {
    $this->get(route('test.dom-transport-pos'))->assertRedirect(route('login'));
    $this->get(route('test.dom-transport-pos.stream', ['warehouse' => 'demo-tpe']))
        ->assertRedirect(route('login'));
});

it('renders authenticated local POS without requiring seeded inventory', function () {
    $this->withoutVite();

    $response = $this->actingAs(User::factory()->create())->get(route('test.dom-transport-pos'));

    $response->assertSee('NIGHT SHIFT / 網頁 POS')
        ->assertSee('data-pos-app', false)
        ->assertSee('demo-tpe')
        ->assertSee(route('test.dom-transport-pos.stream'), false);
});

it('streams ordered binary product packets and writes no inventory data', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('test.dom-transport-pos.stream', [
        'warehouse' => 'demo-tpe',
    ]));
    $content = $response->streamedContent();
    $frames = decodePosDomStream($content);

    $response->assertHeader('Content-Type', 'application/vnd.cg-dom-stream')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Accel-Buffering', 'no');
    expect($frames[0][0])->toBe(DomTransportStreamEncoder::META)
        ->and($frames[0][3])->toBe(240)
        ->and($frames[0][4])->toBeGreaterThan(0)
        ->and($frames[array_key_last($frames)][0])->toBe(DomTransportStreamEncoder::END);

    $packetFrames = collect($frames)->filter(fn (array $frame): bool => $frame[0] === DomTransportStreamEncoder::PACKET)->values();
    expect($packetFrames)->toHaveCount($frames[0][4])
        ->and($packetFrames->pluck(1)->all())->toBe(range(0, $packetFrames->count() - 1))
        ->and(gzdecode($packetFrames[0][9]))->toContain('data-pos-product', 'POP-01-001');
    $this->assertDatabaseCount('inventory_products', 0);
    $this->assertDatabaseCount('warehouse_stocks', 0);
});

it('streams an empty successful catalog for a search without matches', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('test.dom-transport-pos.stream', [
        'warehouse' => 'demo-tpe',
        'q' => 'definitely-no-product-matches-this',
    ]));

    $frames = decodePosDomStream($response->streamedContent());

    expect($frames)->toHaveCount(2)
        ->and($frames[0][0])->toBe(DomTransportStreamEncoder::META)
        ->and($frames[0][3])->toBe(0)
        ->and($frames[0][4])->toBe(0)
        ->and($frames[1][0])->toBe(DomTransportStreamEncoder::END);
});

it('keeps global item offsets when final producer group is partial', function () {
    config()->set('dom_transport.demo.catalog_items', 25);
    config()->set('dom_transport.demo.items_per_packet', 10);

    $response = $this->actingAs(User::factory()->create())->get(route('test.dom-transport-pos.stream', [
        'warehouse' => 'demo-tpe',
    ]));
    $packets = collect(decodePosDomStream($response->streamedContent()))
        ->filter(fn (array $frame): bool => $frame[0] === DomTransportStreamEncoder::PACKET)
        ->values();

    expect($packets->pluck(4)->all())->toBe([0, 10, 20])
        ->and($packets->pluck(5)->all())->toBe([10, 10, 5]);
});

it('emits a safe error frame when catalog crosses a hard DOM limit', function () {
    config()->set('dom_transport.hard_limits.max_nodes', 10);
    config()->set('dom_transport.demo.catalog_items', 2);

    $response = $this->actingAs(User::factory()->create())->get(route('test.dom-transport-pos.stream', [
        'warehouse' => 'demo-tpe',
    ]));
    $frames = decodePosDomStream($response->streamedContent());

    expect($frames)->toHaveCount(2)
        ->and($frames[0][0])->toBe(DomTransportStreamEncoder::META)
        ->and($frames[1][0])->toBe(DomTransportStreamEncoder::ERROR)
        ->and($frames[1][2])->toBe('Catalog stream stopped safely.');
});

it('returns 422 JSON for invalid stream query', function (array $query, string $field) {
    $response = $this->actingAs(User::factory()->create())->getJson(
        route('test.dom-transport-pos.stream', $query),
    );

    $response->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing warehouse' => [[], 'warehouse'],
    'unknown warehouse' => [['warehouse' => 'unknown'], 'warehouse'],
    'oversized search' => [['warehouse' => 'demo-tpe', 'q' => str_repeat('x', 65)], 'q'],
]);

it('escapes database product content before placing it in a binary frame', function () {
    config()->set('dom_transport.demo.catalog_items', 1);
    $warehouse = Warehouse::factory()->create(['active' => true]);
    $product = InventoryProduct::factory()->create([
        'sku' => 'SAFE-ONE',
        'name' => '<script>alert(1)</script>',
    ]);
    WarehouseStock::factory()->for($warehouse)->for($product, 'product')->create([
        'quantity' => 5,
        'reserved_quantity' => 0,
    ]);

    $response = $this->actingAs(User::factory()->create())->get(route('test.dom-transport-pos.stream', [
        'warehouse' => 'warehouse-'.$warehouse->id,
        'q' => 'SAFE-ONE',
    ]));
    $packet = collect(decodePosDomStream($response->streamedContent()))
        ->first(fn (array $frame): bool => $frame[0] === DomTransportStreamEncoder::PACKET);
    $html = gzdecode($packet[9]);

    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>alert(1)</script>');
});

it('returns 404 when local POS experiment is disabled', function () {
    config()->set('dom_transport.demo.enabled', false);

    $this->actingAs(User::factory()->create())
        ->get(route('test.dom-transport-pos'))
        ->assertNotFound();
    $this->actingAs(User::factory()->create())
        ->getJson(route('test.dom-transport-pos.stream'))
        ->assertNotFound();
});
