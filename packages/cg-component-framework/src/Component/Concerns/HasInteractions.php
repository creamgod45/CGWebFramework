<?php

namespace Cg\ComponentFramework\Component\Concerns;

use Cg\ComponentFramework\Support\Linker\LinkerAttributes;
use Cg\ComponentFramework\Support\Linker\LinkerMode;
use Cg\ComponentFramework\Support\Linker\LinkerRegistry;
use Cg\ComponentFramework\Support\RenderAttributes;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * 把既有的 Linker、客戶端 state 與 renderBlade 能力掛到元件根節點。
 * 沒有呼叫對應方法時不產生屬性，也不建立 Linker instance。
 */
trait HasInteractions
{
    /** @var array{alias: string, params: array, mode: LinkerMode}|null */
    protected ?array $linkerConfiguration = null;

    /** @var array{name: string, allow: array}|null */
    protected ?array $renderObjectConfiguration = null;

    /** @var array{controller: string, method: string, params: array, target: ?string, extra: array}|null */
    protected ?array $renderBladeConfiguration = null;

    public function linker(string $alias, array $params = []): static
    {
        $this->linkerConfiguration = [
            'alias' => $alias,
            'params' => $params,
            'mode' => LinkerMode::Stateful,
        ];

        return $this;
    }

    public function stateless(string $alias): static
    {
        $this->linkerConfiguration = [
            'alias' => $alias,
            'params' => [],
            'mode' => LinkerMode::Stateless,
        ];

        return $this;
    }

    public function renderObject(
        string $name,
        array $allow = ['render'],
    ): static {
        $this->renderObjectConfiguration = compact('name', 'allow');

        return $this;
    }

    public function renderBlade(
        string $controller,
        string $method = 'components',
        array $params = [],
        ?string $target = null,
        array $extra = [],
    ): static {
        $this->renderBladeConfiguration = compact(
            'controller',
            'method',
            'params',
            'target',
            'extra',
        );

        return $this;
    }

    public function interactionAttributes(): HtmlString
    {
        $attributes = [];

        if ($this->renderObjectConfiguration !== null) {
            $attributes[] = (string) RenderAttributes::object(...$this->renderObjectConfiguration);
        }

        if ($this->linkerConfiguration !== null) {
            $alias = $this->linkerConfiguration['alias'];
            $actualMode = LinkerRegistry::mode($alias);
            $expectedMode = $this->linkerConfiguration['mode'];

            if ($actualMode !== $expectedMode) {
                throw new InvalidArgumentException(
                    "Linker [{$alias}] 是 ".($actualMode->value ?? '未註冊')
                    ."，不能用 {$expectedMode->value} helper 掛載。"
                );
            }

            $attributes[] = (string) LinkerAttributes::mount(
                $alias,
                $this->linkerConfiguration['params'],
            );
        }

        if ($this->renderBladeConfiguration !== null) {
            $attributes[] = (string) RenderAttributes::render(...$this->renderBladeConfiguration);
        }

        return new HtmlString(implode(' ', array_filter($attributes)));
    }

    protected function hasLinker(string $alias): bool
    {
        return ($this->linkerConfiguration['alias'] ?? null) === $alias;
    }
}
