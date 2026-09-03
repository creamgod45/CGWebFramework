<?php

namespace App\Support\DomTransport;

use App\Support\HtmlMinifier;
use DomainException;
use DOMElement;
use DOMText;

class DomHtmlChunkPlanner
{
    /**
     * @param  array<string, mixed>|null  $settings
     */
    public function __construct(
        private readonly DomTransportAnalyzer $analyzer,
        private readonly ?array $settings = null,
    ) {}

    /**
     * Split only complete, explicitly marked direct children.
     *
     * @return array{containers: list<array{id: string, packets: list<array{id: string, first_item: int, item_count: int, source_bytes: int, elements: int, html: string}>}>, packet_count: int}
     */
    public function plan(string $html): array
    {
        $settings = $this->resolvedSettings();
        $chunks = $settings['chunks'] ?? [];
        $containerAttribute = $this->attributeName($chunks, 'container_attribute', 'data-dom-chunk-container');
        $itemAttribute = $this->attributeName($chunks, 'item_attribute', 'data-dom-chunk-item');
        $targetBytes = $this->positiveInteger($chunks, 'max_packet_bytes', 32_768);
        $hardBytes = $this->positiveInteger($chunks, 'hard_packet_bytes', 65_536);
        $maxElements = $this->positiveInteger($chunks, 'max_packet_elements', 800);
        $itemsPerPacket = $this->positiveInteger($chunks, 'items_per_packet', 25);
        $maxPackets = $this->positiveInteger($chunks, 'max_packets', 100);

        if ($targetBytes > $hardBytes) {
            throw new DomainException('Chunk target bytes cannot exceed hard packet bytes.');
        }

        $sourceMetrics = $this->analyzer->analyze($html, $containerAttribute, $itemAttribute);
        $this->guardSourceLimits($sourceMetrics, $settings['hard_limits'] ?? []);

        $root = $this->analyzer->parse($html);
        $containers = [];
        $containerIds = [];
        $packetCount = 0;

        foreach ($root->getElementsByTagName('*') as $container) {
            if (! $container instanceof DOMElement || ! $container->hasAttribute($containerAttribute)) {
                continue;
            }

            if ($this->hasChunkContainerAncestor($container, $containerAttribute)) {
                throw new DomainException('Nested chunk containers are not supported.');
            }

            $id = trim($container->getAttribute($containerAttribute));
            $id = $id !== '' ? $id : 'container-'.(count($containers) + 1);
            if (isset($containerIds[$id])) {
                throw new DomainException("Duplicate chunk container id: {$id}.");
            }
            $containerIds[$id] = true;

            $items = $this->markedItems($container, $itemAttribute, $containerAttribute);
            if ($items === []) {
                throw new DomainException("Chunk container {$id} has no marked items.");
            }

            $packets = [];
            $packet = null;

            foreach ($items as $itemIndex => $item) {
                $serialized = $item->ownerDocument?->saveHTML($item);
                if (! is_string($serialized)) {
                    throw new DomainException("Unable to serialize chunk item {$itemIndex} in {$id}.");
                }
                $itemHtml = HtmlMinifier::compress($serialized);
                $metrics = $this->analyzer->analyze($itemHtml, $containerAttribute, $itemAttribute);

                if ($metrics->sourceBytes > $hardBytes) {
                    throw new DomainException("Chunk item {$itemIndex} in {$id} exceeds hard packet bytes.");
                }
                if ($metrics->elements > $maxElements) {
                    throw new DomainException("Chunk item {$itemIndex} in {$id} exceeds packet element limit.");
                }

                $startsNewPacket = $packet === null
                    || $packet['item_count'] >= $itemsPerPacket
                    || $targetBytes < $packet['source_bytes'] + $metrics->sourceBytes
                    || $maxElements < $packet['elements'] + $metrics->elements;

                if ($startsNewPacket) {
                    if ($packet !== null) {
                        $packets[] = $packet;
                    }

                    $packetCount++;
                    if ($packetCount > $maxPackets) {
                        throw new DomainException('Chunk plan exceeds packet count limit.');
                    }

                    $packet = [
                        'id' => 'packet-'.$packetCount,
                        'first_item' => $itemIndex,
                        'item_count' => 0,
                        'source_bytes' => 0,
                        'elements' => 0,
                        'html' => '',
                    ];
                }

                $packet['item_count']++;
                $packet['source_bytes'] += $metrics->sourceBytes;
                $packet['elements'] += $metrics->elements;
                $packet['html'] .= $itemHtml;
            }

            if ($packet !== null) {
                $packets[] = $packet;
            }

            $containers[] = ['id' => $id, 'packets' => $packets];
        }

        if ($containers === []) {
            throw new DomainException('No explicit DOM chunk container found.');
        }

        return ['containers' => $containers, 'packet_count' => $packetCount];
    }

    /** @param array<string, mixed> $limits */
    private function guardSourceLimits(DomTransportMetrics $metrics, array $limits): void
    {
        $checks = [
            'max_source_bytes' => $metrics->sourceBytes,
            'max_elements' => $metrics->elements,
            'max_nodes' => $metrics->nodes,
        ];

        foreach ($checks as $name => $value) {
            $limit = $this->positiveInteger($limits, $name, PHP_INT_MAX);
            if ($value > $limit) {
                throw new DomainException("DOM source exceeds {$name}.");
            }
        }
    }

    private function hasChunkContainerAncestor(DOMElement $container, string $containerAttribute): bool
    {
        $parent = $container->parentNode;

        while ($parent instanceof DOMElement) {
            if ($parent->hasAttribute($containerAttribute)) {
                return true;
            }
            $parent = $parent->parentNode;
        }

        return false;
    }

    /**
     * @return list<DOMElement>
     */
    private function markedItems(
        DOMElement $container,
        string $itemAttribute,
        string $containerAttribute,
    ): array {
        $items = [];

        foreach ($container->childNodes as $child) {
            if ($child instanceof DOMText && trim($child->textContent) === '') {
                continue;
            }

            if (! $child instanceof DOMElement || ! $child->hasAttribute($itemAttribute)) {
                throw new DomainException('Chunk containers may contain only marked item elements and whitespace.');
            }

            if ($child->hasAttribute($containerAttribute)) {
                throw new DomainException('Nested chunk containers are not supported.');
            }

            $items[] = $child;
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function resolvedSettings(): array
    {
        return $this->settings ?? config('dom_transport');
    }

    /** @param array<string, mixed> $settings */
    private function attributeName(array $settings, string $key, string $default): string
    {
        $name = $settings[$key] ?? $default;

        return is_string($name) && $name !== '' ? $name : $default;
    }

    /** @param array<string, mixed> $settings */
    private function positiveInteger(array $settings, string $key, int $default): int
    {
        return max(1, (int) ($settings[$key] ?? $default));
    }
}
