<?php

namespace Cg\ComponentFramework\Attributes\Linker;

use Attribute;

/**
 * 必須登入（Auth::check()）。可標在整個 Linker 類別上，也可標在單一方法上。
 *
 *   #[RequiresAuth]
 *   class WarehouseLinker extends LinkerComponent
 *
 * 為什麼路由已經有 auth middleware 還要這個：元件的安全邊界要寫在元件身上。
 * /linker/* 是所有元件共用的端點，路由群組哪天被調整、或元件被搬到
 * 公開的端點，靠路由的保護就會無聲消失；這個屬性跟著類別走。
 *
 * $guard 為 null 時用預設 guard。
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class RequiresAuth
{
    public function __construct(
        public ?string $guard = null,
    ) {}
}
