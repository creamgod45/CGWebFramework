<?php

use App\Component\Alert\Alert;
use App\Component\Button\Button;
use App\Component\Callout\Callout;
use App\Component\Card\Card;
use App\Component\Toast\Toast;
use Illuminate\Support\HtmlString;

it('renders semantic dismissible alerts with actions and escaped content', function () {
    $html = Alert::make('<script>alert(1)</script>')
        ->key('save-error')
        ->title('儲存失敗')
        ->danger()
        ->dismissible(label: '關閉錯誤')
        ->actions([
            Button::make('重試')->linkerCall('retry'),
        ])
        ->toHtml();

    expect($html)
        ->toContain('data-component="alert"')
        ->toContain('cg-feedback--danger')
        ->toContain('role="alert"')
        ->toContain('aria-live="assertive"')
        ->toContain('aria-atomic="true"')
        ->toContain('data-icon="x"')
        ->toContain('儲存失敗')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>')
        ->toContain('data-render-blade-object="alert-')
        ->toContain('data-render-allow="state:read state:write"')
        ->toContain('data-state-init="visible=true"')
        ->toContain('data-state-show="visible"')
        ->toContain('data-state-set="visible=false"')
        ->toContain('aria-label="關閉錯誤"')
        ->toContain('data-linker-bind=');
});

it('keeps non-dismissible alerts free of client state and supports icon overrides', function () {
    $html = Alert::make('一般資訊')->info()->icon(null)->toHtml();

    expect($html)
        ->toContain('role="status"')
        ->toContain('aria-live="polite"')
        ->not->toContain('data-render-blade-object=')
        ->not->toContain('data-state-show=')
        ->not->toContain('data-icon=')
        ->not->toContain('cg-feedback__close');
});

it('renders callouts as inline aside feedback with trusted html support', function () {
    $html = Callout::make(new HtmlString('<strong data-trusted>部署完成</strong>'))
        ->title('正式環境')
        ->success()
        ->icon('check')
        ->actions([Button::make('查看紀錄')->variant('outline')])
        ->toHtml();

    expect($html)
        ->toContain('<aside')
        ->toContain('data-component="callout"')
        ->toContain('cg-callout')
        ->toContain('cg-feedback--success')
        ->toContain('<strong data-trusted>部署完成</strong>')
        ->toContain('data-icon="check"')
        ->toContain('查看紀錄');
});

it('renders static toast payloads for the existing notification runtime', function () {
    $html = Toast::make('資料已更新')
        ->id('profile-saved')
        ->title('成功')
        ->success()
        ->timeout(4500)
        ->delay(200)
        ->actions([Button::make('復原')->linkerCall('rollback')])
        ->toHtml();

    expect($html)
        ->toContain('data-component="toast"')
        ->toContain('data-notify-static')
        ->toContain('data-notify-id="profile-saved"')
        ->toContain('data-notify-kind="toast"')
        ->toContain('data-notify-timeout="4500"')
        ->toContain('data-notify-delay="200"')
        ->toContain('cg-note--success')
        ->toContain('role="status"')
        ->toContain('data-notify-action="dismiss"')
        ->toContain('復原')
        ->not->toContain('data-render-blade-object=');
});

it('supports permanent non-closeable toasts', function () {
    $html = Toast::make('背景作業仍在執行')->warning()->stay(false)->toHtml();

    expect($html)
        ->toContain('data-notify-timeout="0"')
        ->toContain('cg-note--warning')
        ->not->toContain('data-notify-action="dismiss"');
});

it('evaluates feedback closures once per render', function () {
    $calls = ['title' => 0, 'message' => 0];

    Alert::make(function () use (&$calls) {
        $calls['message']++;

        return '內容';
    })->title(function () use (&$calls) {
        $calls['title']++;

        return '標題';
    })->toHtml();

    expect($calls)->toBe(['title' => 1, 'message' => 1]);
});

it('validates feedback types state names timing ids and action boundaries', function () {
    expect(fn () => Alert::make('錯誤')->type('critical'))
        ->toThrow(InvalidArgumentException::class, 'Alert type')
        ->and(fn () => Alert::make('錯誤')->dismissible(label: '  '))
        ->toThrow(InvalidArgumentException::class, 'close label')
        ->and(fn () => Alert::make('錯誤')->visibilityState('bad key'))
        ->toThrow(InvalidArgumentException::class, 'state key')
        ->and(fn () => Alert::make('錯誤')->actions([Card::make('不是 Action')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Contracts\\ActionComponent')
        ->and(fn () => Toast::make('錯誤')->id('bad id'))
        ->toThrow(InvalidArgumentException::class, 'Toast id')
        ->and(fn () => Toast::make('錯誤')->timeout(-1))
        ->toThrow(InvalidArgumentException::class, 'timeout')
        ->and(fn () => Toast::make('錯誤')->delay(-1))
        ->toThrow(InvalidArgumentException::class, 'delay');
});
