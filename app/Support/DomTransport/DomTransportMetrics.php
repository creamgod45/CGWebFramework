<?php

namespace App\Support\DomTransport;

final readonly class DomTransportMetrics
{
    public function __construct(
        public int $sourceBytes,
        public int $elements,
        public int $nodes,
        public int $maxDepth,
        public int $maxChildren,
        public int $chunkContainers,
        public int $chunkItems,
    ) {}

    /** @return array{source_bytes: int, elements: int, nodes: int, max_depth: int, max_children: int, chunk_containers: int, chunk_items: int} */
    public function toArray(): array
    {
        return [
            'source_bytes' => $this->sourceBytes,
            'elements' => $this->elements,
            'nodes' => $this->nodes,
            'max_depth' => $this->maxDepth,
            'max_children' => $this->maxChildren,
            'chunk_containers' => $this->chunkContainers,
            'chunk_items' => $this->chunkItems,
        ];
    }
}
