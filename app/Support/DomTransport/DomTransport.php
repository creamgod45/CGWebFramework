<?php

namespace App\Support\DomTransport;

use App\Support\HtmlMinifier;

/**
 * Unified entry point for policy, HTML minification, compression, and chunking.
 *
 * The result is loop-friendly:
 *
 *     foreach ($transport->prepare($html) as $packet) {
 *         // Send or persist $packet['payload'] with $packet['encoding'].
 *     }
 */
class DomTransport
{
    /**
     * @param  array<string, mixed>|null  $settings
     */
    public function __construct(
        private readonly DomTransportPolicy $policy,
        private readonly DomHtmlChunkPlanner $chunkPlanner,
        private readonly DomTransportCompressor $compressor,
        private readonly ?array $settings = null,
    ) {}

    public function prepare(string $html): DomTransportResult
    {
        $assessment = $this->policy->evaluate($html);
        $decision = $assessment['decision'];

        $packets = match ($decision) {
            DomTransportDecision::Passthrough => [$this->identityPacket($html)],
            DomTransportDecision::InlineHtml => [$this->compressedPacket(
                HtmlMinifier::compress($html),
                'packet-1',
                null,
                0,
                1,
            )],
            DomTransportDecision::MarkedChunks => $this->chunkPackets($html),
            DomTransportDecision::VirtualizationRequired,
            DomTransportDecision::Rejected => [],
        };

        return new DomTransportResult(
            decision: $decision,
            metrics: $assessment['metrics'],
            packets: $packets,
            reasons: $assessment['reasons'],
            algorithm: $this->algorithmName(),
        );
    }

    /**
     * @return list<array{id: string, container_id: ?string, first_item: int, item_count: int, source_bytes: int, payload_bytes: int, encoding: string, content_type: string, payload: string}>
     */
    private function chunkPackets(string $html): array
    {
        $plan = $this->chunkPlanner->plan($html);
        $packets = [];

        foreach ($plan['containers'] as $container) {
            foreach ($container['packets'] as $packet) {
                $packets[] = $this->compressedPacket(
                    $packet['html'],
                    $packet['id'],
                    $container['id'],
                    $packet['first_item'],
                    $packet['item_count'],
                );
            }
        }

        return $packets;
    }

    /**
     * @return array{id: string, container_id: ?string, first_item: int, item_count: int, source_bytes: int, payload_bytes: int, encoding: string, content_type: string, payload: string}
     */
    private function compressedPacket(
        string $html,
        string $id,
        ?string $containerId,
        int $firstItem,
        int $itemCount,
    ): array {
        return [
            'id' => $id,
            'container_id' => $containerId,
            'first_item' => $firstItem,
            'item_count' => $itemCount,
            ...$this->compressor->compress($html),
            'content_type' => 'text/html; charset=UTF-8',
        ];
    }

    /**
     * @return array{id: string, container_id: null, first_item: int, item_count: int, source_bytes: int, payload_bytes: int, encoding: string, content_type: string, payload: string}
     */
    private function identityPacket(string $html): array
    {
        return [
            'id' => 'packet-1',
            'container_id' => null,
            'first_item' => 0,
            'item_count' => 1,
            'source_bytes' => strlen($html),
            'payload_bytes' => strlen($html),
            'encoding' => 'identity',
            'content_type' => 'text/html; charset=UTF-8',
            'payload' => $html,
        ];
    }

    private function algorithmName(): string
    {
        $settings = $this->settings ?? config('dom_transport');
        $name = $settings['algorithm']['name'] ?? 'explicit-boundary-greedy-v1';

        return is_string($name) && $name !== '' ? $name : 'explicit-boundary-greedy-v1';
    }
}
