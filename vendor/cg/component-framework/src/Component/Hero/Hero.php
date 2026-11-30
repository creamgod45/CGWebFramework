<?php

namespace Cg\ComponentFramework\Component\Hero;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Schema\Actions;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Hero extends Component
{
    public const ALIGNMENTS = ['start', 'center'];

    public const SIZES = ['sm', 'md', 'lg'];

    public const TONES = ['default', 'muted', 'primary', 'dark'];

    protected string $view = 'cg-component::Hero.HeroView';

    protected string|Htmlable|Closure $title;

    protected string|Htmlable|Closure|null $eyebrow = null;

    protected string|Htmlable|Closure|null $description = null;

    protected NodeCollection $body;

    protected ?Component $media = null;

    protected Actions $actions;

    protected int $headingLevel = 1;

    protected string $alignment = 'start';

    protected string $size = 'md';

    protected string $tone = 'default';

    final protected function __construct(string|Htmlable|Closure $title)
    {
        $this->title = $title;
        $this->body = new NodeCollection($this);
        $this->actions = Actions::make();
    }

    public static function make(string|Htmlable|Closure $title): static
    {
        return new static($title);
    }

    public function eyebrow(string|Htmlable|Closure|null $eyebrow): static
    {
        $this->eyebrow = $eyebrow;

        return $this;
    }

    public function description(string|Htmlable|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function body(mixed $content): static
    {
        $this->body = new NodeCollection($this, items: is_iterable($content) ? $content : [$content]);

        return $this;
    }

    public function media(?Component $media): static
    {
        $this->media = $media;

        return $this;
    }

    public function actions(Actions|iterable $actions): static
    {
        $this->actions = $actions instanceof Actions ? $actions : Actions::make($actions);

        return $this;
    }

    public function headingLevel(int $level): static
    {
        if ($level < 1 || $level > 3) {
            throw new InvalidArgumentException('Hero headingLevel 必須介於 1 到 3。');
        }

        $this->headingLevel = $level;

        return $this;
    }

    public function align(string $alignment): static
    {
        if (! in_array($alignment, self::ALIGNMENTS, true)) {
            throw new InvalidArgumentException('Hero alignment 只接受 start 或 center。');
        }

        $this->alignment = $alignment;

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Hero size 只接受 sm、md 或 lg。');
        }

        $this->size = $size;

        return $this;
    }

    public function tone(string $tone): static
    {
        if (! in_array($tone, self::TONES, true)) {
            throw new InvalidArgumentException('Hero tone 不受支援。');
        }

        $this->tone = $tone;

        return $this;
    }

    protected function viewData(): array
    {
        $title = $this->evaluate($this->title);
        $eyebrow = $this->evaluate($this->eyebrow);
        $description = $this->evaluate($this->description);

        $this->assertContent($title, 'title', false);
        $this->assertContent($eyebrow, 'eyebrow');
        $this->assertContent($description, 'description');

        $body = $this->body->all();
        $actionComponents = $this->actions->getComponents()->all();
        $actions = clone $this->actions;
        $actions->components($actionComponents);

        return [
            'title' => $title,
            'eyebrow' => $eyebrow,
            'description' => $description,
            'body' => new NodeCollection($this, items: $body),
            'hasBody' => $body !== [],
            'media' => $this->media,
            'actions' => $actions,
            'hasActions' => $actionComponents !== [],
            'headingLevel' => $this->headingLevel,
            'alignment' => $this->alignment,
            'size' => $this->size,
            'tone' => $this->tone,
        ];
    }

    private function assertContent(mixed $value, string $property, bool $nullable = true): void
    {
        if ($nullable && $value === null) {
            return;
        }

        if (! is_string($value) && ! $value instanceof Htmlable) {
            throw new InvalidArgumentException("Hero {$property} 必須是字串或 Htmlable。");
        }

        if (is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException("Hero {$property} 不可為空。");
        }
    }
}
