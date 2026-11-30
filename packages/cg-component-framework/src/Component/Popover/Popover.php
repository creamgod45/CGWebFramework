<?php

namespace Cg\ComponentFramework\Component\Popover;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Popover extends Component
{
    public const PLACEMENTS = ['top', 'right', 'bottom', 'left'];

    public const ALIGNS = ['start', 'center', 'end'];

    public const WIDTHS = ['sm', 'md', 'lg'];

    protected string $view = 'cg-component::Popover.PopoverView';

    protected Component $trigger;

    protected NodeCollection $content;

    protected string|Htmlable|Closure|null $title = null;

    protected ?string $accessibleLabel = null;

    protected string $placement = 'bottom';

    protected string $align = 'start';

    protected string $width = 'md';

    protected int $offset = 8;

    protected bool $open = false;

    protected bool $dismissible = true;

    protected string $closeLabel = '關閉浮動內容';

    protected string $stateKey = 'open';

    protected string $popoverId;

    final protected function __construct(Component $trigger, mixed $content = null)
    {
        $this->trigger = $trigger;
        $this->content = new NodeCollection(
            $this,
            items: $content === null ? [] : (is_iterable($content) ? $content : [$content]),
        );
        $this->popoverId = 'cg-popover-'.Str::random(10);
    }

    public static function make(Component $trigger, mixed $content = null): static
    {
        return new static($trigger, $content);
    }

    public function id(string $id): static
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_:.-]*$/', $id)) {
            throw new InvalidArgumentException("Popover id 不合法 [{$id}]。");
        }

        $this->popoverId = $id;

        return $this;
    }

    public function content(mixed $content): static
    {
        $this->content = new NodeCollection(
            $this,
            items: is_iterable($content) ? $content : [$content],
        );

        return $this;
    }

    public function title(string|Htmlable|Closure|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function label(?string $label): static
    {
        if ($label !== null && trim($label) === '') {
            throw new InvalidArgumentException('Popover accessible label 不可為空。');
        }

        $this->accessibleLabel = $label;

        return $this;
    }

    public function placement(string $placement, string $align = 'start'): static
    {
        if (! in_array($placement, self::PLACEMENTS, true)) {
            throw new InvalidArgumentException('Popover placement 只接受 top、right、bottom 或 left。');
        }

        if (! in_array($align, self::ALIGNS, true)) {
            throw new InvalidArgumentException('Popover align 只接受 start、center 或 end。');
        }

        $this->placement = $placement;
        $this->align = $align;

        return $this;
    }

    public function width(string $width): static
    {
        if (! in_array($width, self::WIDTHS, true)) {
            throw new InvalidArgumentException('Popover width 只接受 sm、md 或 lg。');
        }

        $this->width = $width;

        return $this;
    }

    public function offset(int $pixels): static
    {
        if ($pixels < 0 || $pixels > 64) {
            throw new InvalidArgumentException('Popover offset 必須介於 0 到 64。');
        }

        $this->offset = $pixels;

        return $this;
    }

    public function open(bool $condition = true): static
    {
        $this->open = $condition;

        return $this;
    }

    public function dismissible(bool $condition = true, string $label = '關閉浮動內容'): static
    {
        if ($condition && trim($label) === '') {
            throw new InvalidArgumentException('Popover close label 不可為空。');
        }

        $this->dismissible = $condition;
        $this->closeLabel = $label;

        return $this;
    }

    public function stateKey(string $key): static
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("Popover state key 不合法 [{$key}]。");
        }

        $this->stateKey = $key;

        return $this;
    }

    protected function viewData(): array
    {
        $title = $this->evaluate($this->title);

        if ($title !== null && ! is_string($title) && ! $title instanceof Htmlable) {
            throw new InvalidArgumentException('Popover title Closure 必須回傳字串、Htmlable 或 null。');
        }

        if (($title === null || $title === '') && $this->accessibleLabel === null) {
            throw new InvalidArgumentException('Popover 需要 title 或 accessible label。');
        }

        $titleId = $title === null || $title === '' ? null : $this->popoverId.'-title';
        $this->trigger
            ->attribute('data-floating-trigger', true)
            ->attribute('aria-haspopup', 'dialog')
            ->attribute('aria-controls', $this->popoverId)
            ->attribute('aria-expanded', $this->open ? 'true' : 'false');

        $seed = $this->nodeKey ?? 'instance-'.spl_object_id($this);
        $scope = 'popover-'.Str::lower(substr(hash('xxh128', $seed), 0, 12));
        $this->renderObject($scope, ['state:read', 'state:write']);

        return [
            'trigger' => $this->trigger,
            'content' => $this->content,
            'title' => $title,
            'titleId' => $titleId,
            'accessibleLabel' => $this->accessibleLabel,
            'placement' => $this->placement,
            'align' => $this->align,
            'width' => $this->width,
            'offset' => $this->offset,
            'open' => $this->open,
            'dismissible' => $this->dismissible,
            'closeLabel' => $this->closeLabel,
            'stateKey' => $this->stateKey,
            'popoverId' => $this->popoverId,
        ];
    }
}
