<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Support\Linker\InstanceStore;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Linker 元件：一組可以被前端具名呼叫的業務方法。
 *
 * 模型是 **RPC + 伺服器端狀態**，不是狀態往返：
 *   - 前端只拿一個不透明的 instance id，看不到也改不到狀態
 *   - 因此不需要 HMAC 簽章、不需要 hydrate/dehydrate、不怕欄位被竄改
 *   - 步驟型流程（精靈）天然安全：第 5 步的 guard 在伺服器，跳不過去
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

    /* 派發 -------------------------------------------------------------- */

    /**
     * 前端呼叫的唯一入口。
     *
     * 順序是刻意的：暴露 → 授權 → 驗證 → 執行。
     * 授權在驗證之前，因為「沒權限」不該因為參數格式不對而變成 422 ——
     * 那會洩漏「參數對了就有東西」這件事。
     */
    public function dispatch(string $method, array $args, int $userId): LinkerResponse
    {
        $reflection = $this->exposedMethod($method);

        if ($reflection === null) {
            return LinkerResponse::policy(__('linker.unknown_method'));
        }

        if (! $this->passesAuthorize($reflection, $args)) {
            return LinkerResponse::policy();
        }

        $validated = $this->validateArgs($reflection, $args);

        if ($validated instanceof LinkerResponse) {
            return $validated;
        }

        $computable = $this->attribute($reflection, Computable::class);

        try {
            if ($computable?->cache) {
                return Cache::remember(
                    $this->cacheKey($method, $validated, $userId),
                    $computable->seconds,
                    fn () => $reflection->invoke($this, $validated)
                );
            }

            return $reflection->invoke($this, $validated);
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

    protected function passesAuthorize(ReflectionMethod $reflection, array $args): bool
    {
        $rule = $this->attribute($reflection, Authorize::class);

        if ($rule === null) {
            return true;
        }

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

        return 'linker:computed:'.static::$alias.":{$method}:{$userId}:".md5(json_encode($args));
    }

    /** @template T @param class-string<T> $attribute @return T|null */
    protected function attribute(ReflectionMethod $reflection, string $attribute): ?object
    {
        $found = $reflection->getAttributes($attribute);

        return $found === [] ? null : $found[0]->newInstance();
    }

    /* 快照 -------------------------------------------------------------- */

    public function persist(int $userId): void
    {
        InstanceStore::write($userId, $this->instance, static::$alias, $this->state, $this->rev);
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
        $component->persist($userId);

        return $component;
    }
}
