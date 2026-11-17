<?php

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('列表頁把三種彈出視窗與步驟卡片都渲染出來', function () {
    $user = User::factory()->create();

    $html = $this->actingAs($user)->get(route('ticket.index'))
        ->assertOk()
        ->getContent();

    // 三個視窗、三種進場方式
    expect($html)
        ->toContain('data-modal="newTicket"')
        ->toContain('data-modal-variant="center"')
        ->toContain('data-modal="ticketPreview"')
        ->toContain('data-modal-variant="right"')
        ->toContain('data-modal="ticketGuide"')
        ->toContain('data-modal-variant="left"');

    // 精靈的第一步在伺服器渲染時就在了 —— 開視窗不會有第二趟請求
    expect($html)
        ->toContain('cg-wizard-steps')
        ->toContain('data-state-is="step=1"')
        ->toContain('data-linker-call="next"');

    // 開視窗只是寫一個客戶端狀態
    expect($html)->toContain('data-state-set="newTicket=true"');
});

it('兩個版本的精靈都在頁面上，差別只在「下一步」那一顆', function () {
    $user = User::factory()->create();

    $html = $this->actingAs($user)->get(route('ticket.index'))->assertOk()->getContent();

    // 兩個視窗、兩個重畫用的注入點
    expect($html)
        ->toContain('data-modal="newTicket"')
        ->toContain('data-modal="quickTicket"')
        ->toContain('id="ticket-wizard-host"')
        ->toContain('id="ticket-quick-wizard-host"');

    // 命名空間分開，草稿才不會互相蓋
    expect($html)
        ->toContain('data-render-blade-object="ticketWizard"')
        ->toContain('data-render-blade-object="ticketQuickWizard"');

    // 伺服器版的「下一步」是一次呼叫；本地版是寫一個數字
    expect($html)
        ->toContain('data-linker-call="next"')
        ->toContain('data-linker-extra')
        ->toContain('data-state-set="step=2"');

    // 本地版整個流程只有這一個請求
    expect($html)->toContain('data-linker-call="quickSubmit"');
});

it('開單精靈的視窗是 static —— 遮罩與 Esc 不會清掉填到一半的表單', function () {
    $user = User::factory()->create();

    expect($this->actingAs($user)->get(route('ticket.index'))->getContent())
        ->toContain('data-modal-static');
});

it('別人的工單看不到', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $ticket = Ticket::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($stranger)->get(route('ticket.view', $ticket))->assertForbidden();
    $this->actingAs($owner)->get(route('ticket.view', $ticket))->assertOk();
});

it('被指派的處理者看得到', function () {
    $owner = User::factory()->create();
    $handler = User::factory()->create();

    $ticket = Ticket::factory()->assignedTo($handler)->create(['user_id' => $owner->id]);

    $this->actingAs($handler)->get(route('ticket.view', $ticket))->assertOk();
});
