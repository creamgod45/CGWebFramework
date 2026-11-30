<?php

use App\Component\Button\Button;
use App\Component\Card\Card;
use App\Component\Drawer\Drawer;
use App\Component\DropdownMenu\DropdownMenu;
use App\Component\Link\Link;
use App\Component\Modal\Modal;
use App\Component\Stack\Stack;
use App\Schema\Actions;

it('uses native disclosure semantics for dropdown menus', function () {
    $dropdown = DropdownMenu::make('更多', [
        Link::make('檢視', '/orders/1')->key('view'),
        Button::make('封存')->key('archive'),
    ])->placement('end')->width('lg')->open();

    $html = Actions::make([$dropdown])->toHtml();

    expect($html)
        ->toContain('<details')
        ->toContain('<summary')
        ->toContain('data-component="dropdown-menu"')
        ->toContain('cg-dropdown--end')
        ->toContain('cg-dropdown--lg')
        ->toContain(' open')
        ->toContain('href="/orders/1"')
        ->toContain('封存');
});

it('keeps dropdown contents inside the action contract', function () {
    expect(fn () => DropdownMenu::make('錯誤', [Card::make('不是動作')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Contracts\\ActionComponent')
        ->and(fn () => DropdownMenu::make('錯誤')->placement('middle'))
        ->toThrow(InvalidArgumentException::class, 'placement 只接受 start 或 end');
});

it('renders disabled dropdown triggers without an interactive disclosure', function () {
    $html = DropdownMenu::make('停用選單')
        ->linkerCall('shouldNotRun')
        ->disabled()
        ->toHtml();

    expect($html)
        ->toContain('aria-disabled="true"')
        ->not->toContain('<details')
        ->not->toContain('data-linker-bind=');
});

it('composes modal triggers content footer and existing modal state attributes', function () {
    $modal = Modal::make('editOrder', '編輯訂單')
        ->description('修改後請儲存')
        ->body([
            '一般文字 <safe>',
            Card::make('訂單內容')->key('order-card'),
        ])
        ->footer([
            Button::make('取消')->variant('ghost')->color('neutral')->closesModal('editOrder'),
            Button::make('儲存')->type('submit'),
        ])
        ->static()
        ->autofocus('[name=number]');

    $tree = Stack::make([
        $modal->openButton('開啟編輯'),
        $modal,
    ])->renderObject('order-page', ['state:read', 'state:write']);

    $html = $tree->toHtml();

    expect($html)
        ->toContain('data-render-blade-object="order-page"')
        ->toContain('data-state-set="editOrder=true"')
        ->toContain('data-modal="editOrder"')
        ->toContain('data-modal-variant="center"')
        ->toContain('data-modal-static')
        ->toContain('data-modal-focus="[name=number]"')
        ->toContain('aria-labelledby="cg-modal-title-editorder"')
        ->toContain('aria-describedby="cg-modal-description-editorder"')
        ->toContain('id="cg-modal-body-editorder"')
        ->toContain('data-state-set="editOrder=false"')
        ->toContain('一般文字 &lt;safe&gt;')
        ->toContain('訂單內容');
});

it('requires every modal to have an accessible name', function () {
    $modal = Modal::make('unnamed')->body('內容');
    $labelled = Modal::make('labelled')->label('背景工作進度')->body('內容');

    expect(fn () => $modal->modalAttributes())
        ->toThrow(InvalidArgumentException::class, '必須提供 title 或 accessible label')
        ->and($labelled->toHtml())
        ->toContain('aria-label="背景工作進度"');
});

it('evaluates modal labels once per render', function () {
    $evaluations = 0;
    $modal = Modal::make('lazyTitle', function () use (&$evaluations) {
        $evaluations++;

        return '延遲標題';
    });

    expect($modal->toHtml())
        ->toContain('延遲標題')
        ->and($evaluations)->toBe(1);
});

it('uses modal infrastructure for left and right drawers', function () {
    $left = Drawer::make('navigation', '導覽', 'left')->body('選單');
    $right = Drawer::make('activity', '活動紀錄')->body('紀錄');

    expect($left->toHtml())
        ->toContain('data-component="drawer"')
        ->toContain('data-modal-variant="left"')
        ->toContain('cg-modal--left')
        ->and($right->toHtml())
        ->toContain('data-modal-variant="right"')
        ->and(fn () => Drawer::make('bad', '錯誤', 'center'))
        ->toThrow(InvalidArgumentException::class, 'side 只接受 left 或 right');
});
