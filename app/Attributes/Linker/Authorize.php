<?php

namespace App\Attributes\Linker;

use Attribute;

/**
 * 方法層級的授權。
 *
 *   #[Authorize('update', Customer::class, arg: 'id')]
 *
 * model + arg 都給的話，會用 args[arg] 去查那筆資料再過 policy；
 * 只給 ability 的話走類別層級（create / viewAny 這種）。
 *
 * 跟 #[Computable] 分開是刻意的：Computable 回答「這支能不能從前端呼叫」，
 * 這支回答「這個人能不能呼叫」。兩個問題混在一個屬性裡，
 * 看的人會分不清哪個才是安全邊界。
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Authorize
{
    public function __construct(
        public string $ability,
        public ?string $model = null,
        public string $arg = 'id',
    ) {}
}
