<?php

namespace Cg\ComponentFramework\Component\Tooltip;

use Cg\ComponentFramework\Component\Component;
use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Tooltip extends Component
{
    public const PLACEMENTS = ['top', 'right', 'bottom', 'left'];

    protected string $view = 'cg-component::Tooltip.TooltipView';

    protected Component $trigger;

    protected string|Closure $content;

    protected string $placement = 'top';

    protected int $delay = 300;

    protected int $offset = 8;

    protected string $tooltipId;

    final protected function __construct(Component $trigger, string|Closure $content)
    {
        $this->trigger = $trigger;
        $this->content = $content;
        $this->tooltipId = 'cg-tooltip-'.Str::random(10);
    }

    public static function make(Component $trigger, string|Closure $content): static
    {
        return new static($trigger, $content);
    }

    public function id(string $id): static
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_:.-]*$/', $id)) {
            throw new InvalidArgumentException("Tooltip id 不合法 [{$id}]。");
        }

        $this->tooltipId = $id;

        return $this;
    }

    public function placement(string $placement): static
    {
        if (! in_array($placement, self::PLACEMENTS, true)) {
            throw new InvalidArgumentException('Tooltip placement 只接受 top、right、bottom 或 left。');
        }

        $this->placement = $placement;

        return $this;
    }

    public function delay(int $milliseconds): static
    {
        if ($milliseconds < 0 || $milliseconds > 5000) {
            throw new InvalidArgumentException('Tooltip delay 必須介於 0 到 5000 毫秒。');
        }

        $this->delay = $milliseconds;

        return $this;
    }

    public function offset(int $pixels): static
    {
        if ($pixels < 0 || $pixels > 64) {
            throw new InvalidArgumentException('Tooltip offset 必須介於 0 到 64。');
        }

        $this->offset = $pixels;

        return $this;
    }

    protected function viewData(): array
    {
        $content = $this->evaluate($this->content);

        if (! is_string($content)) {
            throw new InvalidArgumentException('Tooltip content Closure 必須回傳字串。');
        }

        $this->trigger
            ->attributeTokens('aria-describedby', $this->tooltipId)
            ->attribute('data-floating-trigger', true);

        return [
            'trigger' => $this->trigger,
            'content' => $content,
            'placement' => $this->placement,
            'delay' => $this->delay,
            'offset' => $this->offset,
            'tooltipId' => $this->tooltipId,
        ];
    }
}
