<?php

namespace Cg\ComponentFramework\Component\Concerns;

use InvalidArgumentException;

trait HasActionInteraction
{
    use HasLinkerCall;

    public function stateSet(string $key, mixed $value): static
    {
        $this->assertStateKey($key);

        return $this->attribute(
            'data-state-set',
            $key.'='.json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    public function stateToggle(string $key): static
    {
        $this->assertStateKey($key);

        return $this->attribute('data-state-toggle', $key);
    }

    public function opensModal(string $key): static
    {
        return $this->stateSet($key, true);
    }

    public function closesModal(string $key): static
    {
        return $this->stateSet($key, false);
    }

    private function assertStateKey(string $key): void
    {
        if (! preg_match('/^@?[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("不合法的 state key [{$key}]。");
        }
    }
}
