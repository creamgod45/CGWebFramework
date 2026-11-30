<?php

namespace App\Enums;

/**
 * 單一檔案在上傳流程中的狀態。
 * JS 端用同一組字串，兩邊的狀態機才不會走鐘。
 */
enum FileDropStatus: string
{
    /** 剛加入，尚未驗證 */
    case IDLE = 'idle';

    /** 驗證失敗，不會進佇列 */
    case INVALID = 'invalid';

    /** 通過驗證，等待上傳 */
    case QUEUED = 'queued';

    /** 傳輸中 */
    case UPLOADING = 'uploading';

    /** 使用者暫停或伺服器要求退讓 */
    case PAUSED = 'paused';

    /** 全部分塊送完，等伺服器合併 */
    case FINALIZING = 'finalizing';

    /** 完成，已在伺服器列管 */
    case DONE = 'done';

    /** 失敗，可重試 */
    case FAILED = 'failed';

    /** 使用者中斷 */
    case CANCELLED = 'cancelled';

    public function isTerminal(): bool
    {
        return in_array($this, [self::DONE, self::CANCELLED, self::INVALID], true);
    }

    public function canRetry(): bool
    {
        return in_array($this, [self::FAILED, self::CANCELLED, self::PAUSED], true);
    }

    public function label(): string
    {
        return __('filedrop.status.'.$this->value);
    }
}
