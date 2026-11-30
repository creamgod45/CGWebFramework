<?php

namespace Cg\ComponentFramework\Support;

use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * 彈出視窗的屬性產生器，供 @modal / @modalOpen / @modalClose 使用。
 *
 * 一個視窗只有兩件事：**它是哪一個狀態 key**，以及**它從哪裡進來**。
 * 兩件事都寫在模板上，看一眼就知道，不用去追 JS：
 *
 *   <div class="cg-modal cg-modal--right" @modal('ticketPreview', 'right')>
 *
 * 產出：
 *   data-modal="ticketPreview"
 *   data-modal-variant="right"
 *   role="dialog" aria-modal="true" tabindex="-1" hidden
 *
 * 開關是純客戶端狀態，走的就是既有的 data-state-set —— 所以
 *
 * @modalOpen / @modalClose 只是把 key 拼成同一組屬性，沒有第二套機制，
 * 也不會產生任何請求。要換視窗裡的內容才用 renderBlade。
 *
 * 值一律過 e()，理由與 RenderAttributes::bag() 完全相同：屬性值會來自
 * 使用者資料，ComponentAttributeBag 的 JS 風格逃脫在 HTML 裡擋不住 "。
 */
class ModalAttributes
{
    /** 三種進場方式。CSS 認 data-modal-variant，這裡只負責擋打錯字 */
    public const VARIANTS = ['center', 'left', 'right'];

    /** options 認得的 key。多打一個就是打錯字，開發期就該炸 */
    public const OPTION_KEYS = ['static', 'focus', 'labelledby', 'describedby'];

    /**
     * 視窗容器本身。
     *
     * @param  string  $key  狀態 key —— 開關記在這裡，也是這個視窗的識別
     * @param  string  $variant  center（中心彈出）／left／right（側邊抽屜）
     * @param  array{static?: bool, focus?: string, labelledby?: string, describedby?: string}  $options
     *                                                                                                    static：遮罩與 Esc 不關閉（送出中、必填流程用）
     *                                                                                                    focus：開啟時要聚焦哪個元素的選擇器，省略就是第一個可聚焦的
     */
    public static function modal(string $key, string $variant = 'center', array $options = []): HtmlString
    {
        if ($key === '') {
            throw new InvalidArgumentException('@modal 需要狀態 key（開關就記在這個 key 上）');
        }

        if (! in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException(
                '@modal 不認得的 variant：'.$variant.'（可用：'.implode(' ', self::VARIANTS).'）'
            );
        }

        $unknown = array_diff(array_keys($options), self::OPTION_KEYS);

        if ($unknown !== []) {
            throw new InvalidArgumentException(
                '@modal 不認得的 option：'.implode(' ', $unknown)
                .'（可用：'.implode(' ', self::OPTION_KEYS).'）'
            );
        }

        return self::bag([
            'data-modal' => $key,
            'data-modal-variant' => $variant,
            'data-modal-static' => ! empty($options['static']),
            'data-modal-focus' => $options['focus'] ?? null,
            'role' => 'dialog',
            'aria-modal' => 'true',
            'aria-labelledby' => $options['labelledby'] ?? null,
            'aria-describedby' => $options['describedby'] ?? null,
            /*
             * 面板自己要可聚焦：視窗裡可能一個按鈕都沒有（純檢視的抽屜），
             * 那時焦點沒地方去，Tab 會直接跑回背景的頁面。
             */
            'tabindex' => '-1',
            // 初始關閉。modal.js 訂閱到真值才拿掉，所以沒有 JS 也不會閃一下
            'hidden' => true,
        ]);
    }

    /**
     * 開啟鈕。
     *
     *   <button type="button" @modalOpen('newTicket')>開新工單</button>
     *
     * 走的就是 data-state-set，所以要待在允許 state:write 的 @renderObject
     * 裡面，而且 key 落在該物件的命名空間 —— 視窗與觸發鈕必須是同一個物件。
     */
    public static function open(string $key): HtmlString
    {
        return self::toggle($key, 'true');
    }

    /**
     *   <button type="button" @modalClose('newTicket')>取消</button>
     */
    public static function close(string $key): HtmlString
    {
        return self::toggle($key, 'false');
    }

    protected static function toggle(string $key, string $value): HtmlString
    {
        if ($key === '') {
            throw new InvalidArgumentException('@modalOpen / @modalClose 需要狀態 key');
        }

        return self::bag(['data-state-set' => $key.'='.$value]);
    }

    /** @see RenderAttributes::bag() 逃脫的理由寫在那裡 */
    protected static function bag(array $attributes): HtmlString
    {
        $html = [];

        foreach ($attributes as $key => $value) {
            if ($value === null || $value === false || $value === '') {
                continue;
            }

            $html[] = $value === true
                ? e($key).'=""'
                : e($key).'="'.e((string) $value).'"';
        }

        return new HtmlString(implode(' ', $html));
    }
}
