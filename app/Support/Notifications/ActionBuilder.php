<?php

namespace App\Support\Notifications;

use App\Enums\NotifyAction;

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

    /** 點下去要打的網址；沒給就只回報動作，由前端自己處理 */
    public function url(?string $url, ?string $method = 'POST'): static
    {
        if ($url === null) {
            return $this;
        }

        $this->url = $url;
        $this->method = strtoupper($method ?: 'POST');

        return $this;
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
