<?php

namespace Cg\ComponentFramework\Attributes\Linker;

use Attribute;

/**
 * 必須登入，而且 email 已驗證（MustVerifyEmail::hasVerifiedEmail()）。
 * 可標在整個 Linker 類別上，也可標在單一方法上。
 *
 *   #[RequiresVerified]
 *   public function submit(array $args): LinkerResponse
 *
 * 隱含 #[RequiresAuth]：沒登入時回的是「請先登入」，不是「請先驗證信箱」。
 * User 模型沒有實作 MustVerifyEmail 的話，登入即視為通過（跟 Laravel 的
 * verified middleware 行為一致）。
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class RequiresVerified
{
    public function __construct(
        public ?string $guard = null,
    ) {}
}
