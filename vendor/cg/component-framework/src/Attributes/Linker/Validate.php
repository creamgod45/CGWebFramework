<?php

namespace Cg\ComponentFramework\Attributes\Linker;

use Attribute;

/**
 * 方法參數的驗證規則。
 *
 *   #[Validate(['name' => 'required|string|max:128'])]
 *
 * 沒有這個屬性的方法**收不到任何參數** —— 未宣告即拒絕。
 * 這條比「宣告了才驗」嚴格：忘記加規則的後果是功能不會動，
 * 而不是「參數沒驗就進到業務邏輯」。
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Validate
{
    /** @param array<string, mixed> $rules */
    public function __construct(
        public array $rules = [],
        public array $messages = [],
    ) {}
}
