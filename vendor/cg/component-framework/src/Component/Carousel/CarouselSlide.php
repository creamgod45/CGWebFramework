<?php

namespace Cg\ComponentFramework\Component\Carousel;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

class CarouselSlide extends Component
{
    protected string $view = 'cg-component::Carousel.CarouselSlideView';

    protected NodeCollection $content;

    protected string|Closure|null $label = null;

    protected string|Htmlable|Closure|null $title = null;

    protected string|Htmlable|Closure|null $description = null;

    final protected function __construct(string $key, mixed $content = null)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("CarouselSlide key 不合法 [{$key}]。");
        }

        $this->nodeKey = $key;
        $this->content = new NodeCollection($this, items: is_iterable($content) ? $content : [$content]);
    }

    public static function make(string $key, mixed $content = null): static
    {
        return new static($key, $content);
    }

    public function content(mixed $content): static
    {
        $this->content = new NodeCollection($this, items: is_iterable($content) ? $content : [$content]);

        return $this;
    }

    public function label(string|Closure|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function caption(
        string|Htmlable|Closure|null $title,
        string|Htmlable|Closure|null $description = null,
    ): static {
        $this->title = $title;
        $this->description = $description;

        return $this;
    }

    /** @return array{content: HtmlString, label: ?string, title: string|Htmlable|null, description: string|Htmlable|null} */
    public function resolve(): array
    {
        $label = $this->evaluate($this->label);
        $title = $this->evaluate($this->title);
        $description = $this->evaluate($this->description);
        $content = $this->content->render();

        if ($label !== null && (! is_string($label) || trim($label) === '')) {
            throw new InvalidArgumentException("CarouselSlide [{$this->nodeKey}] label 必須是非空字串或 null。");
        }

        $this->assertCaption($title, 'title');
        $this->assertCaption($description, 'description');

        if (trim($content->toHtml()) === '') {
            throw new InvalidArgumentException("CarouselSlide [{$this->nodeKey}] 需要 content。");
        }

        return compact('content', 'label', 'title', 'description');
    }

    protected function viewData(): array
    {
        return $this->resolve();
    }

    private function assertCaption(mixed $value, string $property): void
    {
        if ($value === null) {
            return;
        }

        if (! is_string($value) && ! $value instanceof Htmlable) {
            throw new InvalidArgumentException("CarouselSlide [{$this->nodeKey}] {$property} 必須是字串或 Htmlable。");
        }

        if (is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException("CarouselSlide [{$this->nodeKey}] {$property} 不可為空。");
        }
    }
}
