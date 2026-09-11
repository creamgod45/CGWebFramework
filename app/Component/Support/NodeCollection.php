<?php

namespace App\Component\Support;

use App\Component\Contracts\RenderableNode;
use Closure;
use Countable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

/**
 * 所有組合層共用的集合。
 *
 * $accepts 讓層級規則可以被執行期檢查：Schema 只能收 Component、Page
 * 只能收 Schema、Cluster 只能收 Page。Closure 會延遲到 render 時才解析。
 */
final class NodeCollection implements Countable, Htmlable, IteratorAggregate
{
    /** @var array<int, mixed> */
    private array $items = [];

    public function __construct(
        private readonly object $owner,
        private readonly ?string $accepts = null,
        iterable $items = [],
    ) {
        $this->add($items);
    }

    public function add(mixed $items): self
    {
        if ($items === null) {
            return $this;
        }

        if (is_iterable($items) && ! is_string($items) && ! $items instanceof Htmlable) {
            foreach ($items as $item) {
                $this->add($item);
            }

            return $this;
        }

        if (! $items instanceof Closure) {
            $this->assertAccepted($items);
        }

        $this->items[] = $items;

        return $this;
    }

    /** @return array<int, mixed> */
    public function all(): array
    {
        $resolved = [];

        foreach ($this->items as $item) {
            $this->resolveInto($resolved, $item);
        }

        $this->assertUniqueKeys($resolved);

        return $resolved;
    }

    public function isEmpty(): bool
    {
        return $this->all() === [];
    }

    public function count(): int
    {
        return count($this->all());
    }

    public function getIterator(): Traversable
    {
        yield from $this->all();
    }

    public function toHtml(): string
    {
        $html = '';

        foreach ($this->all() as $item) {
            $html .= match (true) {
                $item instanceof Htmlable => $item->toHtml(),
                default => e((string) $item),
            };
        }

        return $html;
    }

    public function render(): HtmlString
    {
        return new HtmlString($this->toHtml());
    }

    /** @param array<int, mixed> $resolved */
    private function resolveInto(array &$resolved, mixed $item): void
    {
        $item = $item instanceof Closure ? $item($this->owner) : $item;

        if ($item === null) {
            return;
        }

        if (is_iterable($item) && ! is_string($item) && ! $item instanceof Htmlable) {
            foreach ($item as $child) {
                $this->resolveInto($resolved, $child);
            }

            return;
        }

        $this->assertAccepted($item);
        $resolved[] = $item;
    }

    private function assertAccepted(mixed $item): void
    {
        if ($this->accepts !== null && ! $item instanceof $this->accepts) {
            $actual = is_object($item) ? $item::class : get_debug_type($item);

            throw new InvalidArgumentException(
                $this->owner::class." 只能包含 {$this->accepts}，收到 {$actual}。"
            );
        }

        if ($this->accepts === null
            && ! is_scalar($item)
            && ! $item instanceof Htmlable) {
            throw new InvalidArgumentException(
                '可渲染集合只接受 scalar 或 Htmlable，收到 '.get_debug_type($item).'。'
            );
        }
    }

    /** @param array<int, mixed> $items */
    private function assertUniqueKeys(array $items): void
    {
        $seen = [];

        foreach ($items as $item) {
            if (! $item instanceof RenderableNode || $item->key() === null) {
                continue;
            }

            if (isset($seen[$item->key()])) {
                throw new InvalidArgumentException(
                    $this->owner::class." 內有重複節點 key [{$item->key()}]。"
                );
            }

            $seen[$item->key()] = true;
        }
    }
}
