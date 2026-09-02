<?php

use App\Http\LinkerComponents\TestLinker;
use App\Models\User;
use App\Support\Linker\LinkerResponse;

beforeEach(function () {
    $this->actingAs(User::factory()->make(['id' => 123]));
});

it('returns raw and formatted numbers for client state', function () {
    $response = (new TestLinker)->dispatch('pow', ['number' => '1250'], 123);

    expect($response->ok)->toBeTrue()
        ->and($response->data)->toHaveKey('number', '1250')
        ->and($response->data)->toHaveKey('output');
});

it('passes a validated keyword to the rendered fragment state', function () {
    $response = (new TestLinker)->dispatch('loadTestSpec1', [
        'keyword' => 'Linker project',
        'unexpected' => 'discarded',
    ], 123);

    expect($response->ok)->toBeTrue()
        ->and($response->data)->toBe(['keyword' => 'Linker project']);
});

it('rejects an oversized rendered fragment keyword', function () {
    $response = (new TestLinker)->dispatch('loadTestSpec1', [
        'keyword' => str_repeat('a', 65),
    ], 123);

    expect($response->ok)->toBeFalse()
        ->and($response->kind)->toBe(LinkerResponse::KIND_VALIDATION)
        ->and($response->errors)->toHaveKey('keyword');
});
