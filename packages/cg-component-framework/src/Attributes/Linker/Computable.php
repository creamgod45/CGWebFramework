<?php

namespace Cg\ComponentFramework\Attributes\Linker;

use Attribute;

/**
 * 暴露閘門：**只有標了這個的方法可以被前端呼叫。**
 *
 * 這是整套設計的攻擊面定義 —— 想知道「前端最多能叫伺服器做什麼」，
 * 就是 grep 這個屬性，不用讀完每個元件。
 *
 * 快取設定放在這裡是為了少一個屬性，但它跟安全無關：
 * cache 為 true 時 key 一定會混入 user id 與參數，
 * 否則就是跨使用者洩漏（見 LinkerComponent::cacheKey）。
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Computable
{
    public function __construct(
        public bool $cache = false,
        public int $seconds = 300,
        public ?array $tags = null,
    ) {}
}
