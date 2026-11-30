<?php

namespace Cg\ComponentFramework\Attributes\Linker;

use Attribute;

/**
 * Gate / policy 授權。可標在方法上，也可標在整個 Linker 類別上，可重複。
 *
 *   #[Authorize('update', Customer::class, arg: 'id')]   方法：查那筆資料再過 policy
 *   #[Authorize('manage-inventory')]                      類別：每一支方法都要過
 *
 * model + arg 都給的話，會用 args[arg] 去查那筆資料再過 policy；
 * 只給 ability 的話走類別層級（create / viewAny / Gate::define 這種）。
 *
 * 類別與方法的規則**疊加**：全部通過才放行，方法不能放寬類別的限制。
 * 檢查順序見 LinkerComponent::checkAccess()。
 *
 * 跟 #[Computable] 分開是刻意的：Computable 回答「這支能不能從前端呼叫」，
 * 這支回答「這個人能不能呼叫」。兩個問題混在一個屬性裡，
 * 看的人會分不清哪個才是安全邊界。
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Authorize
{
    public function __construct(
        public string $ability,
        public ?string $model = null,
        public string $arg = 'id',
    ) {}
}
