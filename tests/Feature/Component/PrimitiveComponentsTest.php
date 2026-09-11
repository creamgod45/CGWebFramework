<?php

use App\Component\Badge\Badge;
use App\Component\Card\Card;
use App\Component\Heading\Heading;
use App\Component\Icon\Icon;
use App\Component\Icon\IconRegistry;
use App\Component\Image\Image;
use App\Component\Separator\Separator;
use App\Component\Stack\Stack;
use App\Schema\Form;
use Illuminate\Support\HtmlString;

afterEach(fn () => IconRegistry::flushCustom());

it('renders registered icons without accepting arbitrary svg markup', function () {
    $decorative = Icon::make('check')->size('lg')->toHtml();
    $semantic = Icon::make('warning')->label('警告')->toHtml();

    expect($decorative)
        ->toContain('data-icon="check"')
        ->toContain('cg-icon--lg')
        ->toContain('aria-hidden="true"')
        ->and($semantic)
        ->toContain('role="img"')
        ->toContain('aria-label="警告"')
        ->and(fn () => Icon::make('missing-icon')->toHtml())
        ->toThrow(InvalidArgumentException::class, '沒有註冊的 Icon');
});

it('supports explicitly registered custom icon paths and escapes attributes', function () {
    IconRegistry::register('brand-mark', 'M1 1 5 5', '0 0 16 16');

    $html = Icon::make('brand-mark')
        ->label('a" onload="bad()')
        ->toHtml();

    expect($html)
        ->toContain('viewBox="0 0 16 16"')
        ->toContain('d="M1 1 5 5"')
        ->toContain('aria-label="a&quot; onload=&quot;bad()"');
});

it('keeps heading semantics separate from visual size', function () {
    $html = Heading::make('<管理中心>')
        ->level(3)
        ->size('2xl')
        ->description('頁面說明')
        ->toHtml();

    expect($html)
        ->toContain('<h3')
        ->toContain('cg-heading--2xl')
        ->toContain('&lt;管理中心&gt;')
        ->toContain('頁面說明')
        ->and(Heading::make(new HtmlString('<span>可信標題</span>'))->toHtml())
        ->toContain('<span>可信標題</span>');
});

it('renders accessible images and rejects unsafe media urls', function () {
    $html = Image::make('/images/avatar.png', '使用者頭像')
        ->dimensions(320, 180)
        ->fit('contain')
        ->eager()
        ->toHtml();

    expect($html)
        ->toContain('src="/images/avatar.png"')
        ->toContain('alt="使用者頭像"')
        ->toContain('width="320"')
        ->toContain('height="180"')
        ->toContain('loading="eager"')
        ->toContain('cg-image--contain')
        ->and(fn () => Image::make('javascript:alert(1)')->toHtml())
        ->toThrow(InvalidArgumentException::class, '安全的相對、http 或 https')
        ->and(fn () => Image::make(' javascript:alert(1)')->toHtml())
        ->toThrow(InvalidArgumentException::class, '安全的相對、http 或 https')
        ->and(fn () => Image::make('/image.png')->dimensions(0, 10))
        ->toThrow(InvalidArgumentException::class, '正整數');
});

it('composes badges with semantic registered icons', function () {
    $html = Badge::make('已完成')
        ->color('success')
        ->size('lg')
        ->icon('check')
        ->rounded(false)
        ->toHtml();

    expect($html)
        ->toContain('data-component="badge"')
        ->toContain('cg-badge--success')
        ->toContain('cg-badge--lg')
        ->toContain('data-icon="check"')
        ->not->toContain('cg-badge--rounded');
});

it('uses semantic separators for horizontal vertical and labeled variants', function () {
    expect(Separator::make()->toHtml())
        ->toContain('<hr')
        ->and(Separator::make()->orientation('vertical')->toHtml())
        ->toContain('role="separator"')
        ->toContain('aria-orientation="vertical"')
        ->and(Separator::make('下一區')->toHtml())
        ->toContain('cg-separator--labeled')
        ->toContain('下一區')
        ->and(fn () => Separator::make('錯誤')->orientation('vertical'))
        ->toThrow(InvalidArgumentException::class, '不支援 label');
});

it('stacks components with constrained layout tokens', function () {
    $stack = Stack::make([
        Badge::make('草稿')->key('status'),
        Card::make('摘要')->key('summary'),
    ])->direction('row')->gap('sm')->align('center')->justify('between')->wrap();

    $html = $stack->toHtml();

    expect($html)
        ->toContain('cg-stack--row')
        ->toContain('cg-stack--gap-sm')
        ->toContain('cg-stack--align-center')
        ->toContain('cg-stack--justify-between')
        ->toContain('cg-stack--wrap')
        ->and(fn () => Stack::make([Form::make()]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Component')
        ->and(fn () => Stack::make()->gap('huge'))
        ->toThrow(InvalidArgumentException::class, 'Stack gap 不支援');
});
