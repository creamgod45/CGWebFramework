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

    /** @var array{controller: string, method: string, params: array, extra: array}|null */
    protected ?array $renderAutoConfiguration = null;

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

    /**
     * 頁面載入後自動向 controller 要內容，取代這個節點裡面的 HTML（等同 Blade 的 @renderAuto）。
     * 節點裡原本的內容就是載入前的佔位，通常放 Skeleton：
     *
     *   Schema::make([Skeleton::make('載入報表')->lines(5)])
     *       ->attribute('id', 'report')
     *       ->renderAuto(ReportController::class, params: ['id' => 3]);
     *
     * 需要三件事，少一件前端就不會動作：
     *   - 節點要有 id（內容塞進 #id）
     *   - 外層要有允許 render 的 renderObject()
     *   - 版型要輸出 @cgEndpoints 與 @cgRuntime（或本專案 layout 的端點 meta）
     *
     * 與 renderBlade() 互斥：那一個是點擊才觸發，兩者會寫同一組 data-render-* 屬性。
     */
    public function renderAuto(
        string $controller,
        string $method = 'components',
        array $params = [],
        array $extra = [],
    ): static {
        $this->renderAutoConfiguration = compact('controller', 'method', 'params', 'extra');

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

        if ($this->renderBladeConfiguration !== null && $this->renderAutoConfiguration !== null) {
            throw new InvalidArgumentException('renderBlade() 與 renderAuto() 不能用在同一個節點：兩者寫同一組 data-render-* 屬性。');
        }

        if ($this->renderBladeConfiguration !== null) {
            $attributes[] = (string) RenderAttributes::render(...$this->renderBladeConfiguration);
        }

        if ($this->renderAutoConfiguration !== null) {
            // 前端把回來的 HTML 塞進 #id；沒有 id 時瀏覽器只會在 console 警告，畫面永遠停在佔位
            $id = $this->getAttribute('id');

            if (! is_string($id) || trim($id) === '') {
                throw new InvalidArgumentException(
                    "renderAuto() 需要節點 id（內容會塞進 #id）：請先呼叫 ->attribute('id', '…')。"
                );
            }

            $attributes[] = (string) RenderAttributes::auto(...$this->renderAutoConfiguration);
        }

        return new HtmlString(implode(' ', array_filter($attributes)));
    }

    protected function hasLinker(string $alias): bool
    {
        return ($this->linkerConfiguration['alias'] ?? null) === $alias;
    }
}
