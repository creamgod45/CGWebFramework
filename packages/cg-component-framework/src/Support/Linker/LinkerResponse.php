<?php

namespace Cg\ComponentFramework\Support\Linker;

use Illuminate\Contracts\Support\Arrayable;

/**
 * Linker 的統一回傳形狀。
 *
 * 這個類別是整套設計的重點，不是 RPC 本身：
 * 傳統寫法裡前端 JS 大半在處理「這次失敗是哪一種、要畫在哪裡」，
 * 把失敗形狀定死之後，前端只需要一個 handler，模組端一行都不用寫。
 *
 * 因為是型別化的建構子，PHP 端**沒辦法**發明新形狀 —— 這是刻意的。
 *
 *   return $this->ok(['step' => 2])
 *       ->call('dom.scrollTo', ['target' => '#form'])
 *       ->then('form.focus', ['target' => '[name=name]']);
 */
class LinkerResponse implements Arrayable
{
    /** 失敗的種類。前端只認這幾個，新增要同步改 linker.js */
    public const KIND_VALIDATION = 'validation';   // 欄位驗證沒過

    public const KIND_POLICY = 'policy';           // 沒有權限

    public const KIND_EXPIRED = 'expired';         // 實例過期，要重新開始

    public const KIND_CONFLICT = 'conflict';       // rev 不合，別的請求先改過了

    public const KIND_SERVICE = 'service';         // 業務規則擋下（餘額不足這類）

    public const KIND_FATAL = 'fatal';             // 例外

    public const KIND_DEBUG = 'debug';             // dd() 中斷，內容在 debug 欄位

    /** @var array<int, array{fn: string, args: array, on: string}> */
    protected array $pipeline = [];

    protected function __construct(
        public readonly bool $ok,
        public readonly array $data = [],
        public readonly ?string $kind = null,
        public readonly ?string $message = null,
        public readonly array $errors = [],
    ) {}

    public static function ok(array $data = []): self
    {
        return new self(true, $data);
    }

    public static function fail(string $kind, ?string $message = null, array $errors = [], array $data = []): self
    {
        return new self(false, $data, $kind, $message, $errors);
    }

    public static function validation(array $errors, ?string $message = null): self
    {
        return self::fail(self::KIND_VALIDATION, $message ?? __('linker.validation'), $errors);
    }

    public static function policy(?string $message = null): self
    {
        return self::fail(self::KIND_POLICY, $message ?? __('linker.policy'));
    }

    public static function expired(): self
    {
        return self::fail(self::KIND_EXPIRED, __('linker.expired'));
    }

    public static function conflict(): self
    {
        return self::fail(self::KIND_CONFLICT, __('linker.conflict'));
    }

    /** dd() 中斷。不是 ok，所以 stateful 不會存狀態、不推進 rev */
    public static function halted(): self
    {
        return self::fail(self::KIND_DEBUG, __('linker.halted'));
    }

    public static function service(string $message, array $data = []): self
    {
        return self::fail(self::KIND_SERVICE, $message, [], $data);
    }

    /* 管線 -------------------------------------------------------------- */

    /**
     * 加一個動作。fn 必須是已註冊的名字，參數會在這裡就驗一次 ——
     * 打錯字在開發期炸掉，不要等到瀏覽器 console。
     */
    public function call(string $fn, array $args = []): self
    {
        return $this->push($fn, $args, 'then');
    }

    /** 語意糖，跟 call() 完全一樣。鏈式讀起來比較順 */
    public function then(string $fn, array $args = []): self
    {
        return $this->push($fn, $args, 'then');
    }

    /** 前面任何一步失敗才跑 */
    public function catch(string $fn, array $args = []): self
    {
        return $this->push($fn, $args, 'catch');
    }

    /** 不管成功失敗都跑 */
    public function always(string $fn, array $args = []): self
    {
        return $this->push($fn, $args, 'always');
    }

    protected function push(string $fn, array $args, string $on): self
    {
        LinkerAction::assertCallable($fn, $args);

        $this->pipeline[] = ['fn' => $fn, 'args' => $args, 'on' => $on];

        return $this;
    }

    /* 輸出 -------------------------------------------------------------- */

    public function toArray(): array
    {
        $payload = [
            'ok' => $this->ok,
            'data' => (object) $this->data,
            'pipeline' => $this->pipeline,
        ];

        if (! $this->ok) {
            $payload['kind'] = $this->kind;
            $payload['message'] = $this->message;
            $payload['errors'] = (object) $this->errors;
        }

        return $payload;
    }
}
