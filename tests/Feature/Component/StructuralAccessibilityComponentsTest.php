<?php

use App\Component\Button\Button;
use App\Component\FieldSet\FieldSet;
use App\Component\FileUpload\FileUpload;
use App\Component\Footer\Footer;
use App\Component\Header\Header;
use App\Component\Hero\Hero;
use App\Component\Image\Image;
use App\Component\ItemList\ItemList;
use App\Component\ItemList\ListItem;
use App\Component\Link\Link;
use App\Component\Navigation\Navigation;
use App\Component\Navigation\NavigationItem;
use App\Component\SkipLink\SkipLink;
use App\Component\Stack\Stack;
use App\Component\TextInput\TextInput;
use App\Component\VisuallyHidden\VisuallyHidden;
use App\Schema\Form;
use Illuminate\Support\HtmlString;

it('renders composable semantic headers with navigation and actions', function () {
    $html = Header::make(new HtmlString('<strong>CG</strong>'))
        ->brand(new HtmlString('<strong>CG</strong>'), '/')
        ->content([
            Navigation::make([
                NavigationItem::make('docs', '文件')->url('/docs'),
            ])->label('主要導覽'),
        ])
        ->actions([
            Button::make('登入')->variant('ghost'),
        ])
        ->variant('dark')
        ->sticky()
        ->compact()
        ->toHtml();

    expect($html)
        ->toContain('<header')
        ->toContain('data-component="header"')
        ->toContain('cg-header--dark')
        ->toContain('cg-header--sticky')
        ->toContain('cg-header--compact')
        ->toContain('class="cg-header__brand" href="/"')
        ->toContain('<strong>CG</strong>')
        ->toContain('data-component="navigation"')
        ->toContain('aria-label="主要導覽"')
        ->toContain('data-component="button"')
        ->toContain('登入');
});

it('resolves lazy header content once and validates header configuration', function () {
    $calls = 0;
    $header = Header::make('品牌')->content([
        function () use (&$calls) {
            $calls++;

            return Image::make('/logo.svg', 'Logo');
        },
    ]);

    expect($header->toHtml())
        ->toContain('src="/logo.svg"')
        ->and($calls)->toBe(1)
        ->and(fn () => Header::make()->brand(null, '/home')->toHtml())
        ->toThrow(InvalidArgumentException::class, '需要 brand')
        ->and(fn () => Header::make('品牌')->brand('品牌', 'javascript:alert(1)')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'URL 不安全')
        ->and(fn () => Header::make('品牌')->variant('glass'))
        ->toThrow(InvalidArgumentException::class, 'variant 不受支援')
        ->and(fn () => Header::make('品牌')->content([Form::make()]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Component');
});

it('renders structured footers with columns actions and escaped copyright', function () {
    $html = Footer::make('<2026 CG>')
        ->columns([
            ItemList::make([
                ListItem::make('privacy', '隱私權')->url('/privacy'),
            ])->label('法律資訊'),
        ])
        ->actions([
            Link::make('服務狀態', 'https://status.example.com')->newTab(),
        ])
        ->variant('muted')
        ->bordered(false)
        ->toHtml();

    expect($html)
        ->toContain('<footer')
        ->toContain('data-component="footer"')
        ->toContain('cg-footer--muted')
        ->not->toContain('cg-footer--bordered')
        ->toContain('cg-footer__columns')
        ->toContain('href="/privacy"')
        ->toContain('href="https://status.example.com"')
        ->toContain('rel="noopener noreferrer"')
        ->toContain('&lt;2026 CG&gt;');
});

it('renders responsive hero regions with media body and typed actions', function () {
    $html = Hero::make('<成熟框架>')
        ->eyebrow('CG Framework')
        ->description(new HtmlString('<em>從元件組合到產品</em>'))
        ->body(['一般內容', new HtmlString('<strong>可信內容</strong>')])
        ->media(Image::make('/hero.jpg', '框架介面')->eager())
        ->actions([
            Link::make('開始使用', '/docs')->variant('solid'),
        ])
        ->headingLevel(2)
        ->align('center')
        ->size('lg')
        ->tone('primary')
        ->toHtml();

    expect($html)
        ->toContain('<section')
        ->toContain('data-component="hero"')
        ->toContain('cg-hero--center')
        ->toContain('cg-hero--lg')
        ->toContain('cg-hero--primary')
        ->toContain('cg-hero--with-media')
        ->toContain('<h2 class="cg-hero__title">&lt;成熟框架&gt;</h2>')
        ->toContain('<em>從元件組合到產品</em>')
        ->toContain('一般內容')
        ->toContain('<strong>可信內容</strong>')
        ->toContain('src="/hero.jpg"')
        ->toContain('href="/docs"');
});

it('validates hero content heading and design tokens', function () {
    expect(fn () => Hero::make(fn () => ' ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'title 不可為空')
        ->and(fn () => Hero::make('標題')->headingLevel(4))
        ->toThrow(InvalidArgumentException::class, '介於 1 到 3')
        ->and(fn () => Hero::make('標題')->align('end'))
        ->toThrow(InvalidArgumentException::class, 'start 或 center')
        ->and(fn () => Hero::make('標題')->tone('danger'))
        ->toThrow(InvalidArgumentException::class, 'tone 不受支援')
        ->and(fn () => Hero::make('標題')->actions([Image::make('/x.jpg')]))
        ->toThrow(InvalidArgumentException::class, 'ActionComponent');
});

it('renders accessible fieldsets and propagates nested multipart requirements', function () {
    $evaluations = 0;
    $fieldset = FieldSet::make('個人資料', [
        TextInput::make('name', '姓名'),
        function () use (&$evaluations) {
            $evaluations++;

            return Stack::make([
                FileUpload::make('avatar', '頭像')->imageOnly(),
            ]);
        },
    ])
        ->key('profile')
        ->description('所有欄位都會公開顯示')
        ->columns(2)
        ->hideLegend()
        ->disabled();

    $html = Form::make([$fieldset])->csrf(false)->toHtml();

    expect($html)
        ->toContain('enctype="multipart/form-data"')
        ->toContain('<fieldset')
        ->toContain('data-component="field-set"')
        ->toContain('cg-fieldset--columns-2')
        ->toContain('<legend class="cg-fieldset__legend cg-visually-hidden">個人資料</legend>')
        ->toContain('disabled')
        ->toContain('aria-describedby="cg-fieldset-')
        ->toContain('所有欄位都會公開顯示')
        ->toContain('data-component="file-upload"')
        ->and($evaluations)->toBe(1);
});

it('enforces fieldset component and content boundaries', function () {
    expect(fn () => FieldSet::make('空群組')->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個 Component')
        ->and(fn () => FieldSet::make('錯誤', [Form::make()]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Component')
        ->and(fn () => FieldSet::make('群組', [TextInput::make('name')])->columns(5))
        ->toThrow(InvalidArgumentException::class, '介於 1 到 4')
        ->and(fn () => FieldSet::make(' ', [TextInput::make('name')])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'legend 不可為空');
});

it('renders safe skip links for keyboard navigation', function () {
    $html = SkipLink::make('#main-content', '<跳至內容>')
        ->position('center')
        ->toHtml();

    expect($html)
        ->toContain('data-component="skip-link"')
        ->toContain('data-skip-link="main-content"')
        ->toContain('href="#main-content"')
        ->toContain('cg-skip-link--center')
        ->toContain('&lt;跳至內容&gt;')
        ->and(fn () => SkipLink::make('main content'))
        ->toThrow(InvalidArgumentException::class, 'target ID 不合法')
        ->and(fn () => SkipLink::make('main')->label(' ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'label 不可為空')
        ->and(fn () => SkipLink::make('main')->position('bottom'))
        ->toThrow(InvalidArgumentException::class, 'position 只接受');
});

it('renders visually hidden text with trusted content and focus reveal', function () {
    $plain = VisuallyHidden::make('<補充文字>')->as('p')->focusable()->toHtml();
    $trusted = VisuallyHidden::make(new HtmlString('<strong>螢幕閱讀器文字</strong>'))->toHtml();

    expect($plain)
        ->toContain('<p')
        ->toContain('data-component="visually-hidden"')
        ->toContain('cg-visually-hidden--focusable')
        ->toContain('&lt;補充文字&gt;')
        ->and($trusted)
        ->toContain('<span')
        ->toContain('<strong>螢幕閱讀器文字</strong>')
        ->and(fn () => VisuallyHidden::make(' ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'content 不可為空')
        ->and(fn () => VisuallyHidden::make('內容')->as('script'))
        ->toThrow(InvalidArgumentException::class, 'tag 只接受');
});
