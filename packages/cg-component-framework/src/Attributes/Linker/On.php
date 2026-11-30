<?php

namespace Cg\ComponentFramework\Attributes\Linker;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::TARGET_CLASS | Attribute::TARGET_FUNCTION)]
class On
{
    public function __construct(
        public string $name,
        public array|string|null $beforeOnNames = null,
        public int $priority = 0,
    ) {}
}
