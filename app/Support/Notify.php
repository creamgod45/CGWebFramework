<?php

namespace App\Support;

use App\Enums\NotifyType;
use App\Support\Notifications\NotifyBuilder;
use Closure;
use Illuminate\Support\Facades\Session;

/**
 * toast / callout 的入口與 session 佇列。
 *
 * PHP 與 JS 兩邊產出的 payload 形狀必須一致，格式如下：
 *
 *   [
 *     'id'          => 'ntf-xxxxxxxx',
 *     'kind'        => 'toast' | 'callout',
 *     'type'        => 'success' | 'info' | 'warning' | 'danger',
 *     'title'       => ?string,
 *     'message'     => string,
 *     'timeout'     => int,        // 毫秒，0 = 不自動關（stay）
 *     'delay'       => int,        // 毫秒，延遲多久才出現
 *     'dismissible' => bool,       // 是否給關閉鈕（closeable）
 *     'target'      => ?string,    // callout 要插入的 CSS 選擇器
 *     'actions'     => [ ['key','label','style','destructive','url','method','event','params'] ]
 *   ]
 */
class Notify
{
    public const SESSION_KEY = 'cg_notify_queue';

    /**
     * 建立 payload。$config 支援三種寫法：
     *   Closure                 —— 走 NotifyBuilder
     *   string | NotifyType     —— 只指定型別
     *   array                   —— 直接給欄位
     */
    public static function toast(string $message, Closure|array|string|NotifyType|null $config = null): array
    {
        return self::build('toast', $message, $config);
    }

    public static function callout(string $message, Closure|array|string|NotifyType|null $config = null): array
    {
        return self::build('callout', $message, $config);
    }

    /** 直接拿 builder 自己組，最後自行 toArray() */
    public static function make(string $kind = 'toast', string $message = ''): NotifyBuilder
    {
        return new NotifyBuilder($kind, $message);
    }

    protected static function build(string $kind, string $message, Closure|array|string|NotifyType|null $config): array
    {
        $builder = new NotifyBuilder($kind, $message);

        if ($config instanceof Closure) {
            // 回傳 builder 或 null 都可以，方便寫成 fn 單行式
            $config($builder) ?: null;
        } elseif ($config instanceof NotifyType || is_string($config)) {
            $builder->type($config);
        } elseif (is_array($config)) {
            self::applyArray($builder, $config);
        }

        return $builder->toArray();
    }

    protected static function applyArray(NotifyBuilder $builder, array $config): void
    {
        // 只在「有值」時才套用；null 代表沒設定，不該餵進 setter
        foreach (['id', 'type', 'title', 'message', 'timeout', 'delay', 'dismissible', 'target'] as $key) {
            if (($config[$key] ?? null) !== null) {
                $builder->{$key}($config[$key]);
            }
        }

        foreach ((array) ($config['actions'] ?? []) as $key => $action) {
            // ['confirm', 'cancel'] 或 ['confirm' => ['label' => ...]] 都支援
            is_int($key)
                ? $builder->action(is_array($action) ? ($action['key'] ?? 'custom') : $action, is_array($action) ? $action : null)
                : $builder->action($key, is_array($action) ? $action : null);
        }
    }

    /** 丟進 session，下次頁面載入時由 partials.notifications 交給 JS 播放 */
    public static function flash(array $payload): array
    {
        $queue = Session::get(self::SESSION_KEY, []);
        $queue[] = $payload;

        Session::flash(self::SESSION_KEY, $queue);

        return $payload;
    }

    /** 取出並清空 */
    public static function pull(): array
    {
        $queue = Session::get(self::SESSION_KEY, []);

        Session::forget(self::SESSION_KEY);

        return is_array($queue) ? $queue : [];
    }
}
