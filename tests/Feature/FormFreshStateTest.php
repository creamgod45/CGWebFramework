<?php

use App\Http\LinkerComponents\CustomerLinker;
use App\Http\LinkerComponents\IssueLinker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('客戶表單重設會先清狀態再強制掛載', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $pipeline = CustomerLinker::mountNew($user->id)
        ->dispatch('reset', [], $user->id)
        ->toArray()['pipeline'];

    expect($pipeline[0])->toMatchArray([
        'fn' => 'state.clear',
        'args' => ['scope' => 'customerForm'],
    ])->and($pipeline[1]['fn'])->toBe('render.fragment')
        ->and($pipeline[1]['args'])->toMatchArray([
            'target' => '#customer-form-host',
            'fresh' => true,
        ]);
});

it('問題單表單重設會先清狀態再強制掛載', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $pipeline = IssueLinker::mountNew($user->id)
        ->dispatch('reset', [], $user->id)
        ->toArray()['pipeline'];

    expect($pipeline[0])->toMatchArray([
        'fn' => 'state.clear',
        'args' => ['scope' => 'issueForm'],
    ])->and($pipeline[1]['fn'])->toBe('render.fragment')
        ->and($pipeline[1]['args'])->toMatchArray([
            'target' => '#issue-form-host',
            'fresh' => true,
        ]);
});

it('客戶表單載入編輯資料時會丟棄同命名空間草稿', function () {
    $user = User::factory()->create();

    $pipeline = CustomerLinker::mountNew($user->id)
        ->edit(['id' => 17])
        ->toArray()['pipeline'];

    expect($pipeline[0])->toMatchArray([
        'fn' => 'state.clear',
        'args' => ['scope' => 'customerForm'],
    ])->and($pipeline[1]['fn'])->toBe('render.fragment')
        ->and($pipeline[1]['args'])->toMatchArray([
            'params' => ['id' => '17'],
            'fresh' => true,
        ]);
});

it('問題單表單載入編輯資料時會丟棄同命名空間草稿', function () {
    $user = User::factory()->create();

    $pipeline = IssueLinker::mountNew($user->id)
        ->edit(['id' => 23])
        ->toArray()['pipeline'];

    expect($pipeline[0])->toMatchArray([
        'fn' => 'state.clear',
        'args' => ['scope' => 'issueForm'],
    ])->and($pipeline[1]['fn'])->toBe('render.fragment')
        ->and($pipeline[1]['args'])->toMatchArray([
            'params' => ['mode' => 'form', 'id' => '23'],
            'fresh' => true,
        ]);
});
