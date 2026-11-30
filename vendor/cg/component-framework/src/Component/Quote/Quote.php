<?php

namespace Cg\ComponentFramework\Component\Quote;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Quote extends Component
{
    public const ALIGNMENTS = ['start', 'center', 'end'];

    public const SIZES = ['sm', 'md', 'lg'];

    protected string $view = 'cg-component::Quote.QuoteView';

    protected string|Htmlable|Closure $content;

    protected string|Htmlable|Closure|null $author = null;

    protected string|Htmlable|Closure|null $sourceTitle = null;

    protected string|Closure|null $sourceUrl = null;

    protected string $alignment = 'start';

    protected string $size = 'md';

    final protected function __construct(string|Htmlable|Closure $content)
    {
        $this->content = $content;
    }

    public static function make(string|Htmlable|Closure $content): static
    {
        return new static($content);
    }

    public function author(string|Htmlable|Closure|null $author): static
    {
        $this->author = $author;

        return $this;
    }

    public function source(string|Htmlable|Closure|null $title, string|Closure|null $url = null): static
    {
        $this->sourceTitle = $title;
        $this->sourceUrl = $url;

        return $this;
    }

    public function align(string $alignment): static
    {
        if (! in_array($alignment, self::ALIGNMENTS, true)) {
            throw new InvalidArgumentException('Quote alignment 只接受 start、center 或 end。');
        }

        $this->alignment = $alignment;

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Quote size 只接受 sm、md 或 lg。');
        }

        $this->size = $size;

        return $this;
    }

    protected function viewData(): array
    {
        $content = $this->evaluate($this->content);
        $author = $this->evaluate($this->author);
        $sourceTitle = $this->evaluate($this->sourceTitle);
        $sourceUrl = $this->evaluate($this->sourceUrl);

        $this->assertContent($content, 'content', false);
        $this->assertContent($author, 'author');
        $this->assertContent($sourceTitle, 'source title');

        if ($sourceUrl !== null && (! is_string($sourceUrl) || ! SafeUrl::link($sourceUrl))) {
            throw new InvalidArgumentException('Quote source URL 不安全。');
        }

        if ($sourceUrl !== null && $sourceTitle === null) {
            throw new InvalidArgumentException('Quote source URL 需要 source title。');
        }

        return compact('content', 'author', 'sourceTitle', 'sourceUrl') + [
            'alignment' => $this->alignment,
            'size' => $this->size,
        ];
    }

    private function assertContent(mixed $value, string $property, bool $nullable = true): void
    {
        if ($nullable && $value === null) {
            return;
        }

        if (! is_string($value) && ! $value instanceof Htmlable) {
            throw new InvalidArgumentException("Quote {$property} 必須是字串或 Htmlable。");
        }

        if (is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException("Quote {$property} 不可為空。");
        }
    }
}
