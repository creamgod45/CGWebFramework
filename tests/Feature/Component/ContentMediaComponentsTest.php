<?php

use App\Component\Avatar\Avatar;
use App\Component\Card\Card;
use App\Component\Carousel\Carousel;
use App\Component\Carousel\CarouselSlide;
use App\Component\Image\Image;
use App\Component\ItemList\ItemList;
use App\Component\ItemList\ListItem;
use App\Component\Quote\Quote;
use App\Component\Video\Video;
use App\Component\Video\VideoSource;
use App\Component\Video\VideoTrack;
use Illuminate\Support\HtmlString;

it('renders image and fallback avatars with status semantics', function () {
    $image = Avatar::make('Ada Lovelace', '/people/ada.jpg')
        ->status('online')
        ->shape('rounded')
        ->size('xl')
        ->eager()
        ->toHtml();
    $fallback = Avatar::make('Grace Hopper')->toHtml();

    expect($image)
        ->toContain('data-component="avatar"')
        ->toContain('data-status="online"')
        ->toContain('cg-avatar--rounded')
        ->toContain('cg-avatar--xl')
        ->toContain('src="/people/ada.jpg"')
        ->toContain('alt="Ada Lovelace"')
        ->toContain('loading="eager"')
        ->toContain('cg-avatar__status--online')
        ->and($fallback)
        ->toContain('role="img"')
        ->toContain('aria-label="Grace Hopper"')
        ->toContain('>GH</span>');
});

it('supports decorative avatars and validates avatar input', function () {
    $html = Avatar::make('裝飾頭像', '/avatar.png')->decorative()->toHtml();

    expect($html)
        ->toContain('aria-hidden="true"')
        ->toContain('alt=""')
        ->not->toContain('role="img"')
        ->and(fn () => Avatar::make(' ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'name 必須是非空字串')
        ->and(fn () => Avatar::make('使用者', 'javascript:alert(1)')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'source 必須是安全')
        ->and(fn () => Avatar::make('使用者')->initials('TOOLONG')->toHtml())
        ->toThrow(InvalidArgumentException::class, '最多 3 個字元')
        ->and(fn () => Avatar::make('使用者')->status('unknown'))
        ->toThrow(InvalidArgumentException::class, 'status 只接受');
});

it('renders typed ordered item lists with rich escaped rows', function () {
    $html = ItemList::make([
        ListItem::make('profile', '<個人資料>')
            ->description('更新公開資料')
            ->meta(new HtmlString('<strong>必要</strong>'))
            ->icon('user')
            ->url('/settings/profile')
            ->current(),
        ListItem::make('security', '安全性')->url('/settings/security')->disabled(),
    ])
        ->ordered(start: 3)
        ->spacing('lg')
        ->divided()
        ->label('設定清單')
        ->toHtml();

    expect($html)
        ->toContain('<ol')
        ->toContain('data-component="item-list"')
        ->toContain('aria-label="設定清單"')
        ->toContain('start="3"')
        ->toContain('cg-item-list--lg')
        ->toContain('cg-item-list--divided')
        ->toContain('data-item="profile"')
        ->toContain('aria-current="page"')
        ->toContain('href="/settings/profile"')
        ->toContain('&lt;個人資料&gt;')
        ->toContain('<strong>必要</strong>')
        ->toContain('data-icon="user"')
        ->toContain('aria-disabled="true"')
        ->not->toContain('href="/settings/security"');
});

it('enforces item list collection and navigation invariants', function () {
    expect(fn () => ItemList::make()->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個 ListItem')
        ->and(fn () => ItemList::make([Card::make('錯誤型別')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\ItemList\\ListItem')
        ->and(fn () => ItemList::make([
            ListItem::make('same', 'A'),
            ListItem::make('same', 'B'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '重複節點 key [same]')
        ->and(fn () => ListItem::make('unsafe', '不安全')->url('javascript:alert(1)')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'URL 不安全')
        ->and(fn () => ItemList::make([
            ListItem::make('one', '一')->current(),
            ListItem::make('two', '二')->current(),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '只能有一個 current')
        ->and(fn () => ItemList::make([
            ListItem::make('one', '一')->current()->disabled(),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'current ListItem 不可為 disabled');
});

it('renders semantic quotes with attribution and safe sources', function () {
    $html = Quote::make('<先理解問題>')
        ->author('Ada')
        ->source(new HtmlString('<em>Notes</em>'), 'https://example.com/notes')
        ->align('center')
        ->size('lg')
        ->toHtml();

    expect($html)
        ->toContain('<figure')
        ->toContain('<blockquote')
        ->toContain('<figcaption')
        ->toContain('<cite')
        ->toContain('&lt;先理解問題&gt;')
        ->toContain('<em>Notes</em>')
        ->toContain('href="https://example.com/notes"')
        ->toContain('cg-quote--center')
        ->toContain('cg-quote--lg')
        ->and(fn () => Quote::make(' ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'content 不可為空')
        ->and(fn () => Quote::make('內容')->source(null, '/source')->toHtml())
        ->toThrow(InvalidArgumentException::class, '需要 source title')
        ->and(fn () => Quote::make('內容')->source('來源', 'javascript:alert(1)')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'URL 不安全');
});

it('renders native video with multiple sources and accessible tracks', function () {
    $html = Video::make(null, '產品示範')
        ->sources([
            VideoSource::make('/media/demo.webm', 'video/webm'),
            VideoSource::make('/media/demo.mp4', 'video/mp4'),
        ])
        ->tracks([
            VideoTrack::make('/media/zh.vtt', 'captions', '繁體中文', 'zh-TW')->default(),
            VideoTrack::make('/media/chapters.vtt', 'chapters', '章節'),
        ])
        ->poster('/media/poster.jpg')
        ->dimensions(1280, 720)
        ->crossOrigin('anonymous')
        ->preload('auto')
        ->autoplay()
        ->loop()
        ->toHtml();

    expect($html)
        ->toContain('<video')
        ->toContain('data-component="video"')
        ->toContain('aria-label="產品示範"')
        ->toContain('poster="/media/poster.jpg"')
        ->toContain('width="1280"')
        ->toContain('height="720"')
        ->toContain('crossorigin="anonymous"')
        ->toContain('preload="auto"')
        ->toContain('controls')
        ->toContain('autoplay')
        ->toContain('muted')
        ->toContain('loop')
        ->and(substr_count($html, '<source'))->toBe(2)
        ->and(substr_count($html, '<track'))->toBe(2)
        ->and($html)
        ->toContain('type="video/webm"')
        ->toContain('kind="captions"')
        ->toContain('srclang="zh-TW"')
        ->toContain('default');
});

it('validates video URLs types tracks and playback policy', function () {
    expect(fn () => Video::make(null, '影片')->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個 VideoSource')
        ->and(fn () => Video::make('javascript:alert(1)', '影片')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'VideoSource source')
        ->and(fn () => VideoSource::make('/movie.mp4', 'invalid')->toHtml())
        ->toThrow(InvalidArgumentException::class, '合法 MIME type')
        ->and(fn () => VideoTrack::make('/caption.vtt', 'captions', '字幕'))
        ->toThrow(InvalidArgumentException::class, '需要 language')
        ->and(fn () => Video::make('/movie.mp4', '影片')->poster('data:text/html,bad')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'poster 必須是安全')
        ->and(fn () => Video::make('/movie.mp4', '影片')->autoplay()->muted(false)->toHtml())
        ->toThrow(InvalidArgumentException::class, 'autoplay 必須同時 muted')
        ->and(fn () => Video::make('/movie.mp4', '影片')->autoplay()->controls(false)->toHtml())
        ->toThrow(InvalidArgumentException::class, 'autoplay 必須保留 controls')
        ->and(fn () => Video::make('/movie.mp4', '影片')->tracks([
            VideoTrack::make('/one.vtt', 'captions', '一', 'zh')->default(),
            VideoTrack::make('/two.vtt', 'subtitles', '二', 'en')->default(),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '只能有一個 default');
});

it('renders stateful accessible carousels with captions and autoplay controls', function () {
    $html = Carousel::make([
        CarouselSlide::make('overview', Image::make('/slides/one.jpg', '第一張'))
            ->label('產品總覽')
            ->caption('<普通標題>', '第一張說明'),
        CarouselSlide::make('details', new HtmlString('<div>可信內容</div>'))
            ->caption(new HtmlString('<strong>細節</strong>')),
    ])
        ->key('product-tour')
        ->active('details')
        ->label('產品導覽')
        ->aspect('square')
        ->effect('fade')
        ->loop(false)
        ->autoplay(4)
        ->toHtml();

    expect($html)
        ->toContain('data-component="carousel"')
        ->toContain('role="region"')
        ->toContain('aria-roledescription="carousel"')
        ->toContain('aria-label="產品導覽"')
        ->toContain('data-carousel="activeSlide"')
        ->toContain('data-carousel-active="details"')
        ->toContain('data-carousel-loop="false"')
        ->toContain('data-carousel-autoplay="4000"')
        ->toContain('data-render-allow="state:read state:write"')
        ->toContain('cg-carousel--square')
        ->toContain('cg-carousel--fade')
        ->toContain('data-carousel-previous')
        ->toContain('data-carousel-next')
        ->toContain('data-carousel-pause')
        ->toMatch('/data-carousel-slide="overview"[^>]+hidden/')
        ->toMatch('/data-carousel-slide="details"[^>]+aria-roledescription="slide"/')
        ->toContain('&lt;普通標題&gt;')
        ->toContain('<strong>細節</strong>')
        ->toContain('<div>可信內容</div>');
});

it('evaluates carousel slide content once and simplifies a single slide', function () {
    $calls = 0;
    $slide = CarouselSlide::make('only', function () use (&$calls): string {
        $calls++;

        return '唯一內容';
    });
    $html = Carousel::make([$slide])->autoplay(5)->toHtml();

    expect($html)
        ->toContain('唯一內容')
        ->not->toContain('data-carousel-previous')
        ->not->toContain('data-carousel-to')
        ->not->toContain('data-carousel-pause')
        ->and($calls)->toBe(1);
});

it('enforces carousel collection keys active values and configuration tokens', function () {
    expect(fn () => Carousel::make()->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個 CarouselSlide')
        ->and(fn () => Carousel::make([Card::make('錯誤型別')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Carousel\\CarouselSlide')
        ->and(fn () => Carousel::make([
            CarouselSlide::make('same', 'A'),
            CarouselSlide::make('same', 'B'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '重複節點 key [same]')
        ->and(fn () => CarouselSlide::make('empty')->toHtml())
        ->toThrow(InvalidArgumentException::class, '需要 content')
        ->and(fn () => Carousel::make([CarouselSlide::make('one', 'A')])->active('missing')->toHtml())
        ->toThrow(InvalidArgumentException::class, '不存在')
        ->and(fn () => Carousel::make()->autoplay(1))
        ->toThrow(InvalidArgumentException::class, '介於 2 到 60')
        ->and(fn () => Carousel::make()->aspect('wide'))
        ->toThrow(InvalidArgumentException::class, 'aspect 不受支援');
});
