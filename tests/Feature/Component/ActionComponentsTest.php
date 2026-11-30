<?php

use App\Component\Button\Button;
use App\Component\ButtonGroup\ButtonGroup;
use App\Component\Card\Card;
use App\Component\Link\Link;
use App\Schema\Actions;

function actionLinkerBinding(string $html): array
{
    preg_match('/data-linker-bind="([^"]+)"/', $html, $matches);

    expect($matches)->toHaveKey(1);

    return json_decode(
        html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
}

it('renders a typed button with icon form values and disabled semantics', function () {
    $html = Button::make('儲存')
        ->type('submit')
        ->name('intent')
        ->value('save')
        ->icon('check')
        ->color('success')
        ->variant('outline')
        ->size('lg')
        ->disabled()
        ->toHtml();

    expect($html)
        ->toContain('data-component="button"')
        ->toContain('type="submit"')
        ->toContain('name="intent"')
        ->toContain('value="save"')
        ->toContain('data-icon="check"')
        ->toContain('cg-action--outline')
        ->toContain('cg-action--success')
        ->toContain('disabled')
        ->toContain('aria-disabled="true"');
});

it('creates accessible icon-only buttons', function () {
    $html = Button::make('關閉')
        ->icon('x')
        ->iconOnly()
        ->variant('ghost')
        ->toHtml();

    expect($html)
        ->toContain('cg-action--icon-only')
        ->toContain('aria-label="關閉"')
        ->toContain('cg-visually-hidden')
        ->and(fn () => Button::make('沒有圖示')->iconOnly()->toHtml())
        ->toThrow(InvalidArgumentException::class, '必須設定 icon');
});

it('maps action calls through the existing validated linker binding contract', function () {
    $button = Button::make('刪除')
        ->linkerCall(
            'remove',
            args: ['id'],
            extra: ['source' => 'card'],
            confirm: ['message' => '確定刪除？', 'danger' => true],
        )
        ->toHtml();

    expect(actionLinkerBinding($button))->toBe([[
        'call' => 'remove',
        'on' => 'click',
        'args' => ['id'],
        'extra' => ['source' => 'card'],
        'prevent' => true,
        'confirm' => ['message' => '確定刪除？', 'danger' => true],
    ]]);
});

it('supports declarative client state actions without javascript', function () {
    $set = Button::make('詳細模式')->stateSet('mode', 'detail')->toHtml();
    $toggle = Button::make('切換')->stateToggle('@sidebar')->toHtml();

    expect($set)
        ->toContain('data-state-set="mode=&quot;detail&quot;"')
        ->and($toggle)
        ->toContain('data-state-toggle="@sidebar"')
        ->and(fn () => Button::make('錯誤')->stateToggle('bad key'))
        ->toThrow(InvalidArgumentException::class, '不合法的 state key');
});

it('renders secure links and adds isolation for new tabs', function () {
    $html = Link::make('文件', 'https://example.com/docs')
        ->newTab()
        ->rel('help')
        ->icon('info', 'after')
        ->download('guide.pdf')
        ->toHtml();

    expect($html)
        ->toContain('href="https://example.com/docs"')
        ->toContain('target="_blank"')
        ->toContain('rel="help noopener noreferrer"')
        ->toContain('download="guide.pdf"')
        ->toContain('data-icon="info"')
        ->and(fn () => Link::make('危險', "\tjavascript:alert(1)")->toHtml())
        ->toThrow(InvalidArgumentException::class, 'Link url 只接受安全');
});

it('removes href and interactions from disabled links', function () {
    $html = Link::make('不能操作', '/orders')
        ->linkerCall('open')
        ->disabled()
        ->toHtml();

    expect($html)
        ->toContain('<span')
        ->toContain('role="link"')
        ->toContain('aria-disabled="true"')
        ->not->toContain('href=')
        ->not->toContain('data-linker-bind=');
});

it('groups only action components and can itself live in an actions schema', function () {
    $group = ButtonGroup::make([
        Button::make('上一頁')->key('previous'),
        Link::make('下一頁', '/page/2')->key('next'),
    ])->orientation('horizontal')->label('分頁動作');

    $html = Actions::make([$group])->toHtml();

    expect($html)
        ->toContain('data-schema="actions"')
        ->toContain('data-component="button-group"')
        ->toContain('aria-label="分頁動作"')
        ->toContain('cg-button-group--attached')
        ->and(fn () => ButtonGroup::make([Card::make('不是動作')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Contracts\\ActionComponent')
        ->and(fn () => Actions::make([Card::make('不是動作')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Contracts\\ActionComponent');
});
