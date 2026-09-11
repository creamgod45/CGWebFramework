<?php

use App\Attributes\Linker\Computable;
use App\Http\LinkerComponents\CustomerLinker;
use App\Http\LinkerComponents\IssueAdminLinker;
use App\Http\LinkerComponents\IssueLinker;
use App\Http\LinkerComponents\LinkerComponent;
use App\Http\LinkerComponents\TicketLinker;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\URL;

/*
|--------------------------------------------------------------------------
| 來源網址白名單
|--------------------------------------------------------------------------
| 這一層擋的是「別的網站把你的端點嵌進去用」—— 瀏覽器不讓頁面偽造 Referer。
| 它擋不住 curl，所以**不是授權機制**，測試也照這個定位寫：驗的是規則有沒有
| 照宣告執行，不是驗它擋得住攻擊者。
*/

class RefererProbeLinker extends LinkerComponent
{
    public static string $alias = 'refererProbe';

    /** @var array<int, string> 每個測試自己設 */
    public static array $urls = [];

    public function allowsRefererUrls(): array
    {
        return static::$urls;
    }

    #[Computable]
    public function ping(array $args): LinkerResponse
    {
        return $this->ok(['pong' => true]);
    }
}

beforeEach(function () {
    RefererProbeLinker::$urls = [];

    config([
        'app.url' => 'http://localhost',
        'linker.strict.referer' => true,
        'linker.strict.require_referer' => false,
    ]);

    URL::useOrigin(config('app.url'));
    URL::forceScheme(parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: null);
});

afterEach(function () {
    URL::useOrigin(null);
    URL::forceScheme(null);
});

function ping(?string $referer = null): LinkerResponse
{
    if ($referer === null) {
        request()->headers->remove('referer');
    } else {
        request()->headers->set('referer', $referer);
    }

    return (new RefererProbeLinker)->dispatch('ping', [], 1);
}

it('沒有宣告白名單就不設限', function () {
    expect(ping('http://evil.test/whatever')->ok)->toBeTrue();
});

it('路徑相符就放行', function () {
    RefererProbeLinker::$urls = ['/ticket/index'];

    expect(ping('http://localhost/ticket/index')->ok)->toBeTrue();
});

it('DNS host 大小寫不同仍視為同源', function () {
    config(['app.url' => 'http://LocalHost']);
    RefererProbeLinker::$urls = ['/ticket/index'];

    expect(ping('http://localhost/ticket/index')->ok)->toBeTrue();
});

it('路徑吃萬用字元', function () {
    RefererProbeLinker::$urls = ['/ticket/*'];

    expect(ping('http://localhost/ticket/view/12')->ok)->toBeTrue()
        ->and(ping('http://localhost/customer/index')->ok)->toBeFalse();
});

it('沒有斜線就當路由名稱比對', function () {
    // 路由名稱是拿 Referer 的路徑反解出來的，所以白名單不用寫死 id
    RefererProbeLinker::$urls = ['ticket.*'];

    expect(ping('http://localhost/ticket/index')->ok)->toBeTrue()
        ->and(ping('http://localhost/customer/index')->ok)->toBeFalse();
});

it('查詢字串不影響比對', function () {
    RefererProbeLinker::$urls = ['/ticket/index'];

    expect(ping('http://localhost/ticket/index?page=3&keyword=x')->ok)->toBeTrue();
});

it('跨來源一律拒絕，就算路徑一樣', function () {
    /*
     * 這是整個機制唯一真正硬的地方：瀏覽器不允許別的來源在 Referer 裡
     * 寫你的 host。路徑相同但 host 不同 = 從別的站打過來的。
     */
    RefererProbeLinker::$urls = ['/ticket/index'];

    $response = ping('http://evil.test/ticket/index');

    expect($response->ok)->toBeFalse()
        ->and($response->kind)->toBe(LinkerResponse::KIND_POLICY);
});

it('沒有 Referer 標頭時預設放行', function () {
    // Referrer-Policy: no-referrer、企業代理、隱私設定都會讓標頭消失，
    // 預設擋掉會誤殺真實使用者
    RefererProbeLinker::$urls = ['/ticket/index'];

    expect(ping()->ok)->toBeTrue();
});

it('require_referer 打開之後沒有標頭就拒絕', function () {
    RefererProbeLinker::$urls = ['/ticket/index'];

    config(['linker.strict.require_referer' => true]);

    expect(ping()->ok)->toBeFalse();
});

it('總開關關掉之後白名單完全不檢查', function () {
    RefererProbeLinker::$urls = ['/ticket/index'];

    config(['linker.strict.referer' => false]);

    expect(ping('http://evil.test/whatever')->ok)->toBeTrue();
});

it('各模組的白名單蓋得住自己的頁面，也擋得住別的模組', function (string $class, string $own, string $other) {
    $component = new $class;

    expect($component->allowsRefererUrlHandler(route($own)))->toBeTrue()
        ->and($component->allowsRefererUrlHandler(route($other)))->toBeFalse();
})->with([
    'customer' => [CustomerLinker::class, 'customer.index', 'ticket.index'],
    'ticket' => [TicketLinker::class, 'ticket.index', 'customer.index'],
    // 管理端路由刻意不在 issue.* 底下，兩邊要互相擋得住
    'issue' => [IssueLinker::class, 'issue.index', 'admin.issue.index'],
    'issueAdmin' => [IssueAdminLinker::class, 'admin.issue.index', 'issue.index'],
]);

it('帶參數的明細頁不用寫進白名單', function () {
    // 路由名稱是拿路徑反解的，所以 ticket.* 自然涵蓋 ticket.view/{ticket}
    expect((new TicketLinker)->allowsRefererUrlHandler(route('ticket.view', 12)))->toBeTrue();
});

it('來源被擋時連方法存不存在都不透露', function () {
    /*
     * 來源檢查排在 exposedMethod() 之前。順序反過來的話，跨站的呼叫者
     * 可以用「unknown_method 還是 referer」的訊息差異把方法名掃出來。
     */
    RefererProbeLinker::$urls = ['/ticket/index'];

    request()->headers->set('referer', 'http://evil.test/ticket/index');

    $response = (new RefererProbeLinker)->dispatch('thisMethodDoesNotExist', [], 1);

    expect($response->message)->toBe(__('linker.referer'));
});
