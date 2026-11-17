<?php

namespace App\Enums;

/**
 * FileDrop 的版面配置。
 *
 * 版型只影響「檔案項目怎麼排」，項目本身的 DOM 結構是共用的，
 * 所以切換版型不需要改任何 JS 邏輯。
 */
enum FileDropLayout: string
{
    /** FilePond 風格：拖放區在上，檔案清單垂直堆疊 */
    case FILEPOND = 'filepond';

    /** 兩欄網格，縮圖為主 */
    case GRID = 'grid';

    /** 彈性換行，項目寬度自適應 */
    case FLEX = 'flex';

    /** 表格：檔名 / 大小 / 狀態 / 操作 分欄 */
    case TABLE = 'table';

    /** 卡片鍥形排列（masonry-like） */
    case CARD = 'card';

    /**
     * 標籤：每個檔案是一顆 chip，像 tag input 那樣行內換行。
     * 檔名過長會截斷，容器高度只隨行數增加，不會被單一長檔名撐爆。
     */
    case TAG = 'tag';

    /** 開發者自訂：由 template 屬性提供 HTML 樣板 */
    case CUSTOM = 'custom';

    public static function coerce(string|self|null $value): self
    {
        return $value instanceof self
            ? $value
            : (self::tryFrom((string) $value) ?? self::FILEPOND);
    }

    /** 版型的根 class，CSS 靠這個切換排列方式 */
    public function cssClass(): string
    {
        return 'cg-filedrop--'.$this->value;
    }

    /** 表格版需要表頭，其餘不用 */
    public function needsHeader(): bool
    {
        return $this === self::TABLE;
    }

    /** 標籤版的檔名輸入框要依內容調寬度，JS 需要知道 */
    public function isCompact(): bool
    {
        return $this === self::TAG;
    }
}
