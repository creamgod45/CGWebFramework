<?php

use App\Component\Card\Card;
use App\Component\ProgressBar\ProgressBar;
use App\Component\ProgressIndicator\ProgressIndicator;
use App\Component\Skeleton\Skeleton;
use App\Component\Spinner\Spinner;
use App\Component\Stepper\Step;
use App\Component\Stepper\Stepper;
use Illuminate\Support\HtmlString;

it('renders determinate progress bars with semantic values', function () {
    $html = ProgressBar::make('上傳進度')
        ->range(0, 200)
        ->value(75)
        ->unit(' MB')
        ->showLabel()
        ->showValue()
        ->color('success')
        ->size('lg')
        ->toHtml();

    expect($html)
        ->toContain('data-component="progress-bar"')
        ->toContain('role="progressbar"')
        ->toContain('aria-label="上傳進度"')
        ->toContain('aria-valuemin="0"')
        ->toContain('aria-valuemax="200"')
        ->toContain('aria-valuenow="75"')
        ->toContain('aria-valuetext="75 MB"')
        ->toContain('style="width: 37.5%"')
        ->toContain('cg-progress-bar--success')
        ->toContain('cg-progress-bar--lg')
        ->toContain('上傳進度')
        ->toContain('75 MB');
});

it('renders indeterminate progress without a fabricated current value', function () {
    $html = ProgressBar::make('等待伺服器')->showValue()->toHtml();

    expect($html)
        ->toContain('is-indeterminate')
        ->toContain('aria-valuemin="0"')
        ->toContain('aria-valuemax="100"')
        ->not->toContain('aria-valuenow')
        ->not->toContain('aria-valuetext')
        ->not->toContain('style="width:');
});

it('renders circular progress indicators from the shared progress contract', function () {
    $html = ProgressIndicator::make('匯入資料')
        ->value(25)
        ->showValue()
        ->color('warning')
        ->size('xl')
        ->toHtml();

    expect($html)
        ->toContain('data-component="progress-indicator"')
        ->toContain('role="progressbar"')
        ->toContain('aria-valuenow="25"')
        ->toContain('aria-valuetext="25%"')
        ->toContain('stroke-dashoffset="75"')
        ->toContain('cg-progress-indicator--warning')
        ->toContain('cg-progress-indicator--xl')
        ->toContain('25%');
});

it('evaluates progress closures once and validates progress values and tokens', function () {
    $calls = 0;

    expect(ProgressBar::make(function () use (&$calls): string {
        return (++$calls).' 處理中';
    })
        ->value(fn () => 50)
        ->toHtml())
        ->toContain('aria-label="1 處理中"')
        ->and($calls)->toBe(1)
        ->and(fn () => ProgressBar::make()->range(10, 10))
        ->toThrow(InvalidArgumentException::class, 'min 必須小於 max')
        ->and(fn () => ProgressBar::make()->value(101)->toHtml())
        ->toThrow(InvalidArgumentException::class, '介於 min 與 max')
        ->and(fn () => ProgressIndicator::make()->value(fn () => INF)->toHtml())
        ->toThrow(InvalidArgumentException::class, '有限數字')
        ->and(fn () => ProgressBar::make()->color('purple'))
        ->toThrow(InvalidArgumentException::class, 'ProgressBar color')
        ->and(fn () => ProgressIndicator::make()->size('xxl'))
        ->toThrow(InvalidArgumentException::class, 'ProgressIndicator size');
});

it('renders semantic and decorative spinners', function () {
    $status = Spinner::make('正在同步')->color('info')->size('lg')->toHtml();
    $decorative = Spinner::make()->decorative()->toHtml();

    expect($status)
        ->toContain('data-component="spinner"')
        ->toContain('role="status"')
        ->toContain('aria-label="正在同步"')
        ->toContain('cg-spinner--info')
        ->toContain('cg-spinner--lg')
        ->and($decorative)
        ->toContain('aria-hidden="true"')
        ->not->toContain('role="status"')
        ->and(fn () => Spinner::make(' '))
        ->toThrow(InvalidArgumentException::class, 'label 不可為空')
        ->and(fn () => Spinner::make()->size('huge'))
        ->toThrow(InvalidArgumentException::class, 'Spinner size');
});

it('renders safe multi-line and shaped skeleton placeholders', function () {
    $text = Skeleton::make('內容載入中')
        ->animation('wave')
        ->dimensions('80%', '1.25rem')
        ->lines(3)
        ->toHtml();
    $avatar = Skeleton::make()->shape('circle')->dimensions(48)->decorative()->toHtml();

    expect($text)
        ->toContain('data-component="skeleton"')
        ->toContain('role="status"')
        ->toContain('aria-label="內容載入中"')
        ->toContain('aria-busy="true"')
        ->toContain('cg-skeleton--wave')
        ->and(substr_count($text, 'cg-skeleton__block'))->toBe(3)
        ->and($text)->toContain('width: 75%; height: 1.25rem')
        ->and($avatar)
        ->toContain('cg-skeleton--circle')
        ->toContain('width: 48px; height: 48px')
        ->toContain('aria-hidden="true"')
        ->not->toContain('role="status"');
});

it('rejects unsafe skeleton dimensions and incompatible shape options', function () {
    expect(fn () => Skeleton::make()->dimensions('100%; color:red'))
        ->toThrow(InvalidArgumentException::class, '安全的 CSS 長度')
        ->and(fn () => Skeleton::make()->dimensions(0))
        ->toThrow(InvalidArgumentException::class, '正數 CSS 長度')
        ->and(fn () => Skeleton::make()->shape('circle')->lines(2)->toHtml())
        ->toThrow(InvalidArgumentException::class, '只適用於 text')
        ->and(fn () => Skeleton::make()->lines(21))
        ->toThrow(InvalidArgumentException::class, '介於 1 到 20');
});

it('derives step states from the active key and preserves real links', function () {
    $html = Stepper::make([
        Step::make('account', '帳號')->url('/signup/account'),
        Step::make('profile', '個人資料')->url('/signup/profile')->description('填寫基本資料'),
        Step::make('payment', '付款')->url('/signup/payment')->disabled(),
    ])
        ->active('profile')
        ->orientation('vertical')
        ->numbered(false)
        ->label('註冊流程')
        ->toHtml();

    expect($html)
        ->toContain('data-component="stepper"')
        ->toContain('aria-label="註冊流程"')
        ->toContain('cg-stepper--vertical')
        ->toMatch('/data-step="account"[^>]+data-status="complete"/')
        ->toMatch('/data-step="profile"[^>]+data-status="current"/')
        ->toMatch('/data-step="payment"[^>]+data-status="pending"/')
        ->toContain('href="/signup/account"')
        ->toContain('href="/signup/profile"')
        ->not->toContain('href="/signup/payment"')
        ->toContain('aria-current="step"')
        ->toContain('aria-disabled="true"')
        ->toContain('data-icon="check"')
        ->toContain('填寫基本資料');
});

it('supports explicit error state and trusted labels while escaping plain text', function () {
    $html = Stepper::make([
        Step::make('safe', '<一般文字>')->complete(),
        Step::make('failed', new HtmlString('<strong>付款失敗</strong>'))->error()->icon('warning'),
    ])->toHtml();

    expect($html)
        ->toContain('&lt;一般文字&gt;')
        ->toContain('<strong>付款失敗</strong>')
        ->toMatch('/data-step="failed"[^>]+data-status="error"/')
        ->toContain('aria-current="step"')
        ->toContain('data-icon="warning"');
});

it('enforces stepper keys types urls and active state invariants', function () {
    expect(fn () => Stepper::make()->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個 Step')
        ->and(fn () => Stepper::make([Card::make('錯誤層級')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Stepper\\Step')
        ->and(fn () => Stepper::make([
            Step::make('same', 'A'),
            Step::make('same', 'B'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '重複節點 key [same]')
        ->and(fn () => Step::make('1-invalid', '錯誤'))
        ->toThrow(InvalidArgumentException::class, 'key 不合法')
        ->and(fn () => Step::make('blank', fn () => ' ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'label 不可為空')
        ->and(fn () => Step::make('unsafe', '不安全')->url('javascript:alert(1)')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'URL 不安全')
        ->and(fn () => Stepper::make([Step::make('first', '第一步')])->active('missing')->toHtml())
        ->toThrow(InvalidArgumentException::class, '不存在')
        ->and(fn () => Stepper::make([Step::make('first', '第一步')->disabled()])->active('first')->toHtml())
        ->toThrow(InvalidArgumentException::class, '不可指向 disabled')
        ->and(fn () => Stepper::make([
            Step::make('one', '一')->current(),
            Step::make('two', '二')->error(),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '只能有一個 current 或 error Step');
});
