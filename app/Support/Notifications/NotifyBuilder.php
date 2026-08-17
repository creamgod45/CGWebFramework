<?php

namespace App\Support\Notifications;

use App\Enums\NotifyAction;
use App\Enums\NotifyType;
use Closure;
use Illuminate\Support\Str;

/**
 * toast / callout 的設定器。
 *
 *   callout('確定要刪除這筆客戶？', function (NotifyBuilder $c) {
 *       $c->danger()
 *         ->title('刪除客戶')
 *         ->target('#customer-panel')
 *         ->confirm(fn ($a) => $a->url(route('customer.delete', $id), 'DELETE'))
 *         ->cancel()
 *         ->action('resend', fn ($a) => $a->label('重寄通知')->event('renderBlade'));
 *   });
 */
class NotifyBuilder
{
    /** toast 預設 6 秒收掉；callout 預設不自動關 */
    public const DEFAULT_TIMEOUT = 6000;

    protected string $id;

    protected NotifyType $type = NotifyType::INFO;

    protected ?string $title = null;

    protected string $message = '';

    protected ?int $timeout = null;

    protected int $delay = 0;

    protected bool $dismissible = true;

    protected ?string $target = null;

    /** @var ActionBuilder[] */
    protected array $actions = [];

    public function __construct(protected string $kind = 'toast', string $message = '')
    {
        $this->id = 'ntf-'.Str::random(8);
        $this->message = $message;
    }

    /* -------------------------------------------------------------- */
    /* 基本設定                                                        */
    /* -------------------------------------------------------------- */

    public function id(string $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function type(string|NotifyType $type): static
    {
        $this->type = NotifyType::coerce($type);

        return $this;
    }

    public function success(): static
    {
        return $this->type(NotifyType::SUCCESS);
    }

    public function info(): static
    {
        return $this->type(NotifyType::INFO);
    }

    public function warning(): static
    {
        return $this->type(NotifyType::WARNING);
    }

    public function danger(): static
    {
        return $this->type(NotifyType::DANGER);
    }

    public function title(?string $title): static
    {
        $this->title = $title ?: $this->title;

        return $this;
    }

    public function message(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    /** 顯示後多久自動關閉，毫秒；0 = 不自動關閉 */
    public function timeout(int $milliseconds): static
    {
        $this->timeout = $milliseconds;

        return $this;
    }

    /** 延遲多久才出現，毫秒 */
    public function delay(int $milliseconds): static
    {
        $this->delay = max(0, $milliseconds);

        return $this;
    }

    /**
     * 常駐不自動關閉。
     *
     * @param  bool  $closeable  false = 連關閉鈕都不給，只能靠動作或程式移除
     */
    public function stay(bool $closeable = true): static
    {
        return $this->timeout(0)->dismissible($closeable);
    }

    /** stay() 的別名 */
    public function sticky(bool $closeable = true): static
    {
        return $this->stay($closeable);
    }

    public function dismissible(bool $dismissible = true): static
    {
        $this->dismissible = $dismissible;

        return $this;
    }

    /** dismissible 的可讀別名 */
    public function closeable(bool $closeable = true): static
    {
        return $this->dismissible($closeable);
    }

    /** callout 要插進哪個容器；不給就走 toast 那個固定角落 */
    public function target(?string $selector): static
    {
        $this->target = $selector ?: $this->target;

        return $this;
    }

    /* -------------------------------------------------------------- */
    /* 動作                                                            */
    /* -------------------------------------------------------------- */

    /** 通用入口；$config 可以是 Closure 或直接給陣列 */
    public function action(string|NotifyAction $key, Closure|array|null $config = null): static
    {
        $action = new ActionBuilder($key);

        if ($config instanceof Closure) {
            $config($action);
        } elseif (is_array($config)) {
            $this->applyArray($action, $config);
        }

        $this->actions[] = $action;

        return $this;
    }

    public function confirm(Closure|array|null $config = null): static
    {
        return $this->action(NotifyAction::CONFIRM, $config);
    }

    public function cancel(Closure|array|null $config = null): static
    {
        return $this->action(NotifyAction::CANCEL, $config);
    }

    public function rollback(Closure|array|null $config = null): static
    {
        return $this->action(NotifyAction::ROLLBACK, $config);
    }

    public function abort(Closure|array|null $config = null): static
    {
        return $this->action(NotifyAction::ABORT, $config);
    }

    public function dismiss(Closure|array|null $config = null): static
    {
        return $this->action(NotifyAction::DISMISS, $config);
    }

    protected function applyArray(ActionBuilder $action, array $config): void
    {
        // 只在「有值」時才套用。JS 端送來的是完整結構，未使用的欄位是 null，
        // 用 array_key_exists 判斷會把 null 餵進 setter。
        foreach (['label', 'style', 'event', 'params', 'destructive'] as $key) {
            if (($config[$key] ?? null) !== null) {
                $action->{$key}($config[$key]);
            }
        }

        if (($config['url'] ?? null) !== null) {
            $action->url($config['url'], $config['method'] ?? 'POST');
        }
    }

    /* -------------------------------------------------------------- */

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'type' => $this->type->value,
            'title' => $this->title,
            'message' => $this->message,
            'timeout' => $this->timeout ?? ($this->kind === 'callout' ? 0 : self::DEFAULT_TIMEOUT),
            'delay' => $this->delay,
            'dismissible' => $this->dismissible,
            'target' => $this->target,
            'actions' => array_map(fn (ActionBuilder $a) => $a->toArray(), $this->actions),
        ];
    }
}
