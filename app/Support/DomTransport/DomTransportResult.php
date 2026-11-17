<?php

namespace App\Support\DomTransport;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * @implements IteratorAggregate<int, array{id: string, container_id: ?string, first_item: int, item_count: int, source_bytes: int, payload_bytes: int, encoding: string, content_type: string, payload: string}>
 */
final readonly class DomTransportResult implements Countable, IteratorAggregate
{
    /**
     * @param  list<array{id: string, container_id: ?string, first_item: int, item_count: int, source_bytes: int, payload_bytes: int, encoding: string, content_type: string, payload: string}>  $packets
     * @param  list<string>  $reasons
     */
    public function __construct(
        public DomTransportDecision $decision,
        public DomTransportMetrics $metrics,
        public array $packets,
        public array $reasons,
        public string $algorithm,
    ) {}

    public function count(): int
    {
        return count($this->packets);
    }

    /** @return Traversable<int, array{id: string, container_id: ?string, first_item: int, item_count: int, source_bytes: int, payload_bytes: int, encoding: string, content_type: string, payload: string}> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->packets);
    }

    public function canTransmit(): bool
    {
        return $this->packets !== [];
    }
}
