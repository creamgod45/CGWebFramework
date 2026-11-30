<?php

namespace Cg\ComponentFramework\Http\LinkerComponents;

use Cg\ComponentFramework\Attributes\Linker\Authorize;
use Cg\ComponentFramework\Attributes\Linker\Computable;
use Cg\ComponentFramework\Attributes\Linker\RequiresAuth;
use Cg\ComponentFramework\Attributes\Linker\RequiresVerified;
use Cg\ComponentFramework\Attributes\Linker\Validate;
use Cg\ComponentFramework\Support\Linker\InstanceStore;
use Cg\ComponentFramework\Support\Linker\LinkerDumps;
use Cg\ComponentFramework\Support\Linker\LinkerHalt;
use Cg\ComponentFramework\Support\Linker\LinkerMode;
use Cg\ComponentFramework\Support\Linker\LinkerResponse;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\VarDumper\VarDumper;
use Throwable;

/**
 * Linker 元件：一組可以被前端具名呼叫的業務方法。
 *
 * 元件用 mode() 宣告 transport 模式，預設是 Stateful。模式差異由 transport
 * 層處理；元件本身只宣告可呼叫的業務方法，兩種模式共用相同 dispatch contract。
 *
 * Stateful 模式是 **RPC + 伺服器端狀態**，不是狀態往返：
 *   - 前端只拿一個不透明的 instance id，看不到也改不到狀態
 *   - 步驟型流程（精靈）的 guard 在伺服器，不能由前端跳過
 *
 * 元件**不回 HTML、不碰 DOM**。回的是：
 *   data     —— 寫進客戶端狀態存放區，由既有的 data-state-* 自己上畫
 *   pipeline —— 具名動作序列，由 linker.js 查表執行（沒有 eval）
 *
 * 三套系統的分工：renderBlade 負責 HTML 運輸、state 負責客戶端記憶、
 * linker 負責業務往返。誰都不越界。
 */
abstract class LinkerComponent
{
    /** 前端用的別名，同時是 LinkerRegistry 的 key */
    public static string $alias = '';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateful;
    }

    /** 這個實例的 uuid。mount 時產生，之後每次呼叫都帶著 */
    public string $instance = '';

    /** 伺服器端狀態。只有元件自己碰得到 */
    protected array $state = [];

    /** 樂觀鎖版本號。前端帶舊的來就回 conflict */
    public int $rev = 0;

    final public function __construct() {}

    /* 生命週期 ---------------------------------------------------------- */

    /** 第一次掛載（伺服器渲染頁面時）。在這裡準備初始狀態 */
    public function mount(array $params = []): void {}

    /** 每次呼叫前 —— 已經有狀態了，適合準備衍生資料 */
    public function booted(): void {}

    /* 狀態 -------------------------------------------------------------- */

    protected function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->state, $key, $default);
    }

    protected function set(string $key, mixed $value): static
    {
        data_set($this->state, $key, $value);

        return $this;
    }

    protected function forget(string $key): static
    {
        unset($this->state[$key]);

        return $this;
    }

    public function state(): array
    {
        return $this->state;
    }

    public function fillState(array $state): static
    {
        $this->state = $state;

        return $this;
    }

    /* 回應建構 ---------------------------------------------------------- */

    protected function ok(array $data = []): LinkerResponse
    {
        return LinkerResponse::ok($data);
    }

    protected function service(string $message, array $data = []): LinkerResponse
    {
        return LinkerResponse::service($message, $data);
    }

    /* 除錯 -------------------------------------------------------------- */

    /**
     * 跟 Laravel 的 dump() 一樣，但輸出跟著 JSON 回到前端，
     * 由 linker.js 顯示成 Laravel 的除錯框（只在 APP_DEBUG=true）。
     *
     *   $this->dump($args);
     *   $this->dump(user: $user, total: $total);   // 具名參數會變成標籤
     *
     * 直接呼叫全域 dump() 也一樣會被收走，不會弄壞 JSON；
     * 這支的好處是可以接著鏈：return $this->dump($x)->ok([...])。
     */
    protected function dump(mixed ...$vars): static
    {
        foreach ($vars as $key => $value) {
            VarDumper::dump($value, is_string($key) ? $key : null);
        }

        return $this;
    }

    /**
     * dump 然後中斷這次呼叫。回 kind=debug：stateful 不存狀態、不推進 rev。
     *
     * 不在 Linker 請求裡（例如頁面渲染時的 mount()）就退回 Laravel 的 dd()。
     */
    protected function dd(mixed ...$vars): never
    {
        if (! LinkerDumps::active()) {
            dd(...$vars);
        }

        $this->dump(...$vars);

        throw new LinkerHalt;
    }

    /* 派發 -------------------------------------------------------------- */

    /**
     * 前端呼叫的唯一入口。
     *
     * 順序是刻意的：來源 → 暴露 → 授權 → 驗證 → 執行。
     *
     * 來源在最前面：來源不對的呼叫連「這支方法存不存在」都不該知道。
     * 授權在驗證之前，因為「沒權限」不該因為參數格式不對而變成 422 ——
     * 那會洩漏「參數對了就有東西」這件事。
     */
    public function dispatch(string $method, array $args, int $userId): LinkerResponse
    {
        return $this->dispatchWithLifecycle(
            $method,
            $args,
            $userId,
            static::mode() === LinkerMode::Stateless,
        );
    }

    private function dispatchWithLifecycle(
        string $method,
        array $args,
        int $userId,
        bool $bootAcceptedCall,
    ): LinkerResponse {
        if (! $this->passesRefererCheck()) {
            return LinkerResponse::policy(__('linker.referer'));
        }

        $reflection = $this->exposedMethod($method);

        if ($reflection === null) {
            return LinkerResponse::policy(__('linker.unknown_method'));
        }

        // 排在驗證參數之前：沒權限的人不該從驗證錯誤裡探到任何東西
        $denied = $this->checkAccess($reflection, $args);

        if ($denied !== null) {
            return $denied;
        }

        $validated = $this->validateArgs($reflection, $args);

        if ($validated instanceof LinkerResponse) {
            return $validated;
        }

        $computable = $this->attribute($reflection, Computable::class);

        try {
            // Stateful transport already boots after hydration in its controller.
            // Stateless boots every accepted call, including a computed-cache hit.
            if ($bootAcceptedCall) {
                $this->booted();
            }

            $invoke = fn (): mixed => $reflection->invoke($this, $validated);

            if ($computable?->cache) {
                return Cache::remember(
                    $this->cacheKey($method, $validated, $userId),
                    $computable->seconds,
                    $invoke,
                );
            }

            return $invoke();
        } catch (LinkerHalt) {
            return LinkerResponse::halted();
        } catch (HttpExceptionInterface $e) {
            // 業務程式碼裡的 abort()（例如 claimUploadedFile 擋掉別人的檔案）
            // 要翻成前端認得的 kind，不能一律變成 fatal
            return match ($e->getStatusCode()) {
                401, 403 => LinkerResponse::policy(),
                404 => LinkerResponse::service(__('linker.not_found')),
                409 => LinkerResponse::conflict(),
                422 => LinkerResponse::validation([]),
                default => LinkerResponse::fail(
                    LinkerResponse::KIND_SERVICE,
                    config('app.debug') ? $e->getMessage() : __('linker.fatal')
                ),
            };
        } catch (Throwable $e) {
            report($e);

            // 例外內容不外洩：正式環境只給一句話，細節在 log
            return LinkerResponse::fail(
                LinkerResponse::KIND_FATAL,
                config('app.debug') ? $e->getMessage() : __('linker.fatal')
            );
        }
    }

    /** 只有帶 #[Computable] 的 public 方法才存在於前端的世界 */
    protected function exposedMethod(string $method): ?ReflectionMethod
    {
        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', $method) || ! method_exists($this, $method)) {
            return null;
        }

        $reflection = new ReflectionMethod($this, $method);

        if (! $reflection->isPublic() || $reflection->isStatic()) {
            return null;
        }

        return $this->attribute($reflection, Computable::class) === null ? null : $reflection;
    }

    /* 來源網址 ---------------------------------------------------------- */

    /**
     * 這個元件只准從哪幾頁被呼叫。
     *
     * 回空陣列（預設）＝ 不設限。要知道哪些元件還沒宣告，跑 `linker:list`。
     *
     * 兩種寫法，用開頭的斜線區分：
     *
     *   '/ticket/index'   路徑，完全相符
     *   '/ticket/*'       路徑，萬用字元（Str::is）
     *   'ticket.index'    路由名稱
     *   'ticket.*'        路由名稱，萬用字元
     *
     * 路由名稱是拿 Referer 的**路徑**去反解出來的，所以帶參數的明細頁
     * （ticket.view/{ticket}）也對得上，不用把 id 寫進白名單。
     *
     * 為什麼是方法不是屬性：屬性的預設值只能是常數運算式，
     * `public array $urls = [route('ticket.index')]` 是 fatal error。
     * 要用 route() / config() / 依使用者變化就只能是方法。
     *
     * @return array<int, string>
     */
    public function allowsRefererUrls(): array
    {
        return [];
    }

    /**
     * 整條來源判斷的逃生口。要完全自己決定就覆寫這一支。
     *
     * 預設實作：總開關關了就放行；沒有白名單就放行；有 Referer 就比對，
     * 沒有 Referer 則看 config('linker.strict.require_referer')。
     *
     * **這不是授權機制。** 瀏覽器不讓頁面偽造 Referer，所以它擋得住
     * 「別的網站嵌你的端點」；但 curl 想寫什麼就寫什麼，擋不住腳本。
     * 真正的把關仍然是 #[Computable]、#[Authorize] 與 policy。
     */
    public function allowsRefererUrlHandler(?string $referer): bool
    {
        $allowed = $this->allowsRefererUrls();

        // 沒宣告 = 這個元件不限制來源
        if ($allowed === []) {
            return true;
        }

        /*
         * 沒有 Referer 的情況比想像中常見：Referrer-Policy: no-referrer、
         * 部分企業代理、瀏覽器隱私設定都會把標頭拿掉。預設放行，要鎖死
         * 自己開 require_referer —— 但那會誤殺真實使用者。
         */
        if (blank($referer)) {
            return ! config('linker.strict.require_referer', false);
        }

        // 跨站一律拒絕。這是這個機制唯一真正硬的部分：
        // 瀏覽器不讓別的來源偽造 Referer 的 host
        if (! $this->isSameOrigin($referer)) {
            return false;
        }

        $path = '/'.ltrim((string) parse_url($referer, PHP_URL_PATH), '/');
        $routeName = $this->routeNameOf($path);

        foreach ($allowed as $pattern) {
            // 斜線開頭 = 比路徑，其餘 = 比路由名稱
            $matched = str_starts_with($pattern, '/')
                ? Str::is($pattern, $path)
                : ($routeName !== null && Str::is($pattern, $routeName));

            if ($matched) {
                return true;
            }
        }

        return false;
    }

    /**
     * 跑一次來源檢查並記錄被擋下來的呼叫。
     *
     * 擋下來一定要留 log —— 這種規則失敗時的症狀是「按了沒反應」，
     * 沒有紀錄的話沒有人查得出來是白名單漏寫還是真的被擋。
     */
    protected function passesRefererCheck(): bool
    {
        if (! config('linker.strict.referer', true)) {
            return true;
        }

        $referer = request()->headers->get('referer');

        if ($this->allowsRefererUrlHandler($referer)) {
            return true;
        }

        Log::warning('linker: 來源網址不在白名單', [
            'component' => static::$alias,
            'referer' => $referer,
            'allowed' => $this->allowsRefererUrls(),
            'ip' => request()->ip(),
        ]);

        return false;
    }

    /** Referer 的 scheme + host + port 要跟這個站一樣 */
    protected function isSameOrigin(string $referer): bool
    {
        $parts = parse_url($referer);
        $app = parse_url((string) config('app.url'));

        if (! is_array($parts) || ! is_array($app)) {
            return false;
        }

        // DNS host 名稱不分大小寫；URL generator 會正規化成小寫，但 APP_URL
        // 可能保留專案名稱的大小寫，不能因此把同源頁面誤判成跨站。
        return strtolower((string) ($parts['host'] ?? '')) === strtolower((string) ($app['host'] ?? ''))
            && ($parts['scheme'] ?? null) === ($app['scheme'] ?? null)
            && ($parts['port'] ?? null) === ($app['port'] ?? null);
    }

    /**
     * 用路徑反解路由名稱，對不到就回 null。
     *
     * match() 會順便綁參數但不跑 route model binding，所以這裡不會因為
     * 白名單比對而多打資料庫。
     */
    protected function routeNameOf(string $path): ?string
    {
        try {
            return Route::getRoutes()
                ->match(Request::create($path, 'GET'))
                ->getName();
        } catch (Throwable) {
            return null;
        }
    }

    /* 存取控制 ---------------------------------------------------------- */

    /** 存取控制屬性，排序即檢查順序：先確認是誰，再問能不能 */
    public const ACCESS_ATTRIBUTES = [RequiresAuth::class, RequiresVerified::class, Authorize::class];

    /**
     * 類別上的規則 + 方法上的規則，全部通過才放行。
     *
     * 只能疊加、不能放寬：方法上沒有任何屬性可以取消類別的限制，
     * 所以「新增一支方法忘了標」的結果是跟其他方法一樣嚴格，不是變成漏洞。
     *
     * 不論宣告在哪一層、寫在哪一行，一律依 ACCESS_ATTRIBUTES 的順序檢查：
     * 沒登入就回「請先登入」，而不是一個看不出原因的 policy 失敗。
     *
     * 失敗一律回 kind=policy（前端統一出 toast），不丟例外。
     */
    protected function checkAccess(ReflectionMethod $reflection, array $args): ?LinkerResponse
    {
        foreach (static::accessRules($reflection) as $rule) {
            $denied = match (true) {
                $rule instanceof RequiresAuth => $this->denyGuest($rule->guard),
                $rule instanceof RequiresVerified => $this->denyGuest($rule->guard) ?? $this->denyUnverified($rule->guard),
                $rule instanceof Authorize => $this->passesAuthorize($rule, $args) ? null : LinkerResponse::policy(),
            };

            if ($denied !== null) {
                return $denied;
            }
        }

        return null;
    }

    /**
     * 這支方法要過的所有存取規則：類別（含父類別）在前、方法在後，
     * 再依 ACCESS_ATTRIBUTES 排序。linker:list 也用這一支，顯示與執行不會漂移。
     *
     * @return array<int, RequiresAuth|RequiresVerified|Authorize>
     */
    public static function accessRules(ReflectionMethod $method): array
    {
        $rules = [...static::classAccessRules(), ...self::accessAttributesOn($method)];

        $rank = array_flip(self::ACCESS_ATTRIBUTES);

        // usort 是穩定排序：同一種屬性維持「類別先、方法後」
        usort($rules, fn (object $a, object $b) => $rank[$a::class] <=> $rank[$b::class]);

        return $rules;
    }

    /**
     * 類別層級的規則，連父類別一起收。
     *
     * PHP 的 getAttributes() 不會往上找父類別；不收的話，在共用基底類別
     * 標 #[RequiresAuth] 會被子類別無聲地丟掉。
     *
     * @return array<int, RequiresAuth|RequiresVerified|Authorize>
     */
    public static function classAccessRules(): array
    {
        $rules = [];

        for ($class = new ReflectionClass(static::class); $class !== false && $class->getName() !== self::class; $class = $class->getParentClass()) {
            array_unshift($rules, ...self::accessAttributesOn($class));
        }

        return $rules;
    }

    /** @return array<int, RequiresAuth|RequiresVerified|Authorize> */
    private static function accessAttributesOn(ReflectionClass|ReflectionMethod $target): array
    {
        $rules = [];

        foreach (self::ACCESS_ATTRIBUTES as $attribute) {
            foreach ($target->getAttributes($attribute) as $found) {
                $rules[] = $found->newInstance();
            }
        }

        return $rules;
    }

    protected function denyGuest(?string $guard): ?LinkerResponse
    {
        return Auth::guard($guard)->check()
            ? null
            : LinkerResponse::policy(__('linker.unauthenticated'));
    }

    /** 跟 Laravel 的 verified middleware 一致：沒實作 MustVerifyEmail 的 User 視為通過 */
    protected function denyUnverified(?string $guard): ?LinkerResponse
    {
        $user = Auth::guard($guard)->user();

        return $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()
            ? LinkerResponse::policy(__('linker.unverified'))
            : null;
    }

    protected function passesAuthorize(Authorize $rule, array $args): bool
    {
        if ($rule->model === null) {
            return Gate::allows($rule->ability, $rule->model ?? $this::class);
        }

        $id = $args[$rule->arg] ?? null;

        if ($id === null) {
            return false;
        }

        $model = $rule->model::query()->find($id);

        return $model !== null && Gate::allows($rule->ability, $model);
    }

    /**
     * 沒有 #[Validate] 的方法收不到任何參數。
     *
     * 「未宣告即拒絕」比「宣告了才驗」嚴格：忘記寫規則的後果是功能不會動，
     * 而不是未驗證的輸入直接進到業務邏輯。
     *
     * @return array|LinkerResponse 驗證過的參數，或失敗回應
     */
    protected function validateArgs(ReflectionMethod $reflection, array $args): array|LinkerResponse
    {
        $rules = $this->attribute($reflection, Validate::class);

        if ($rules === null || $rules->rules === []) {
            return [];
        }

        $validator = Validator::make($args, $rules->rules, $rules->messages);

        if ($validator->fails()) {
            return LinkerResponse::validation($validator->errors()->toArray());
        }

        return $validator->validated();
    }

    /**
     * 快取 key 一定要含 user id 與參數。
     * 少了 user id 就是跨使用者洩漏 —— 這在「可快取化」這種
     * 聽起來人畜無害的需求裡最容易出事。
     */
    protected function cacheKey(string $method, array $args, int $userId): string
    {
        ksort($args);

        return 'linker:computed:'.static::$alias.":{$method}:{$userId}:".md5(json_encode($args, JSON_THROW_ON_ERROR));
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $attribute
     * @return T|null
     */
    protected function attribute(ReflectionMethod $reflection, string $attribute): ?object
    {
        $found = $reflection->getAttributes($attribute);

        return $found === [] ? null : $found[0]->newInstance();
    }

    /* 快照 -------------------------------------------------------------- */

    public function persist(int $userId): bool
    {
        return InstanceStore::update($userId, $this->instance, static::$alias, $this->state, $this->rev);
    }

    /**
     * 掛載一個新實例並寫進 store。頁面渲染時呼叫，
     * 回傳的 id 要放進 DOM（data-linker-instance）。
     */
    public static function mountNew(int $userId, array $params = []): static
    {
        $component = new static;
        $component->instance = InstanceStore::newId();
        $component->mount($params);
        if (! InstanceStore::create($userId, $component->instance, static::$alias, $component->state, $component->rev)) {
            throw new RuntimeException('無法建立 Linker 實例');
        }

        return $component;
    }
}
