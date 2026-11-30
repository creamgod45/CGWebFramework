<?php

namespace Cg\ComponentFramework\Component\Concerns;

use Cg\ComponentFramework\Support\Linker\LinkerAttributes;

trait HasLinkerCall
{
    /**
     * 呼叫最近一層 Linker host。參數直接交給既有 LinkerAttributes 驗證，
     * Component 層不建立另一種 binding wire format。
     */
    public function linkerCall(
        string $method,
        string|array|null $args = null,
        array $extra = [],
        string|array|null $confirm = null,
        string $on = 'click',
        ?int $debounce = null,
        bool $prevent = true,
    ): static {
        $binding = [
            'call' => $method,
            'on' => $on,
            'prevent' => $prevent,
        ];

        if ($args !== null) {
            $binding['args'] = $args;
        }

        if ($extra !== []) {
            $binding['extra'] = $extra;
        }

        if ($confirm !== null) {
            $binding['confirm'] = $confirm;
        }

        if ($debounce !== null) {
            $binding['debounce'] = $debounce;
        }

        return $this->attribute(
            'data-linker-bind',
            LinkerAttributes::bindingValue([$binding]),
        );
    }
}
