<?php

namespace App\Support\Notifications;

use App\Enums\NotifyAction;
use Illuminate\Support\Facades\Log;

/**
 * callout 單一動作的設定器。
 *
 *   $c->confirm(fn (ActionBuilder $a) => $a->label('確定刪除')->url(route('customer.delete', $id)))
 */
class ActionBuilder
{
    protected string $key;

    protected ?string $label = null;

    protected ?string $style = null;

    protected ?bool $destructive = null;

    protected ?string $url = null;

    protected string $method = 'POST';

    protected ?string $event = null;

    protected array $params = [];

    public function __construct(string|NotifyAction $key)
    {
        $this->key = $key instanceof NotifyAction ? $key->value : $key;
    }

    // setter 一律容忍 null（等同「不設定」），因為 payload 會在 PHP / JS 之間來回，
    // 未使用的欄位是 null 而不是缺鍵
    public function label(?string $label): static
    {
        $this->label = $label ?: $this->label;

        return $this;
    }

    public function style(?string $style): static
    {
        $this->style = $style ?: $this->style;

        return $this;
    }

    public function primary(): static
    {
        return $this->style('primary');
    }

    public function danger(): static
    {
        return $this->style('danger');
    }

    public function ghost(): static
    {
        return $this->style('ghost');
    }

    /**
     * 點下去要打的網址；沒給就只回報動作，由前端自己處理。
     *
     * 前端拿到 url 之後會 location.assign() 或塞進 form.action，
     * 所以 `javascript:` 這類 scheme 等於直接執行程式碼。actions 有可能
     * 從 /render-blade 的 params 進來（NotifyController），是不可信輸入，
     * 因此在這裡就把 scheme 收斂掉。
     *
     * 不合格的網址會被忽略並記進 log —— 不丟例外是因為惡意請求不該把
     * 伺服器打成 500，但開發時打錯仍然看得到。
     */
    public function url(?string $url, ?string $method = 'POST'): static
    {
        if ($url === null) {
            return $this;
        }

        if (! self::isSafeUrl($url)) {
            Log::warning('notify: rejected action url', ['key' => $this->key, 'url' => $url]);

            return $this;
        }

        $this->url = $url;
        $this->method = strtoupper($method ?: 'POST');

        return $this;
    }

    /**
     * 只放行 http / https 與站內絕對路徑（單一 / 開頭）。
     *
     * 擋掉的有：javascript: / data: / vbscript: 等可執行 scheme、
     * // 開頭的 protocol-relative（會被帶去外站），以及 parse_url 解不出來的怪字串。
     */
    public static function isSafeUrl(string $url): bool
    {
        $url = trim($url);

        if ($url === '' || str_starts_with($url, '//')) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        // parse_url 對 "javascript:x" 會回 "javascript"，對亂碼會回 false。
        // 沒有 scheme 時只收站內絕對路徑
        if ($scheme === null) {
            return str_starts_with($url, '/');
        }

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true);
    }

    /** 改走 CGEvent，例如 event('renderBlade') */
    public function event(?string $event): static
    {
        $this->event = $event ?: $this->event;

        return $this;
    }

    public function params(?array $params): static
    {
        $this->params = $params ?? [];

        return $this;
    }

    /** 破壞性動作，前端會要求二次確認 */
    public function destructive(bool $destructive = true): static
    {
        $this->destructive = $destructive;

        return $this;
    }

    public function toArray(): array
    {
        $semantic = NotifyAction::coerce($this->key);

        return [
            'key' => $this->key,
            'label' => $this->label ?? $semantic->label(),
            'style' => $this->style ?? $semantic->style(),
            'destructive' => $this->destructive ?? $semantic->isDestructive(),
            'url' => $this->url,
            'method' => $this->method,
            'event' => $this->event,
            'params' => $this->params,
        ];
    }
}
