<?php

namespace App\Support\DomTransport;

class DomTransportPolicy
{
    /**
     * @param  array<string, mixed>|null  $settings
     */
    public function __construct(
        private readonly DomTransportAnalyzer $analyzer,
        private readonly ?array $settings = null,
    ) {}

    /**
     * @return array{decision: DomTransportDecision, metrics: DomTransportMetrics, reasons: list<string>}
     */
    public function evaluate(string $html): array
    {
        $settings = $this->resolvedSettings();
        $containerAttribute = $this->attributeName($settings, 'container_attribute', 'data-dom-chunk-container');
        $itemAttribute = $this->attributeName($settings, 'item_attribute', 'data-dom-chunk-item');
        $metrics = $this->analyzer->analyze($html, $containerAttribute, $itemAttribute);

        if (! ($settings['enabled'] ?? false)) {
            return $this->result(DomTransportDecision::Passthrough, $metrics);
        }

        $hardReasons = $this->exceeded($metrics, $settings['hard_limits'] ?? [], [
            'max_source_bytes' => 'source_bytes',
            'max_elements' => 'elements',
            'max_nodes' => 'nodes',
        ]);

        if ($hardReasons !== []) {
            return $this->result(DomTransportDecision::Rejected, $metrics, $hardReasons);
        }

        $inlineReasons = $this->exceeded($metrics, $settings['inline'] ?? [], [
            'max_bytes' => 'source_bytes',
            'max_elements' => 'elements',
            'max_nodes' => 'nodes',
            'max_depth' => 'max_depth',
        ]);

        if ($inlineReasons === []) {
            return $this->result(DomTransportDecision::InlineHtml, $metrics);
        }

        if ($metrics->chunkContainers > 0 && $metrics->chunkItems > 0) {
            return $this->result(DomTransportDecision::MarkedChunks, $metrics, $inlineReasons);
        }

        return $this->result(DomTransportDecision::VirtualizationRequired, $metrics, $inlineReasons);
    }

    /**
     * @param  array<string, mixed>  $limits
     * @param  array<string, string>  $mapping
     * @return list<string>
     */
    private function exceeded(DomTransportMetrics $metrics, array $limits, array $mapping): array
    {
        $values = $metrics->toArray();
        $reasons = [];

        foreach ($mapping as $limitName => $metricName) {
            $limit = max(1, (int) ($limits[$limitName] ?? 1));
            if ($values[$metricName] > $limit) {
                $reasons[] = $limitName;
            }
        }

        return $reasons;
    }

    /**
     * @param  list<string>  $reasons
     * @return array{decision: DomTransportDecision, metrics: DomTransportMetrics, reasons: list<string>}
     */
    private function result(
        DomTransportDecision $decision,
        DomTransportMetrics $metrics,
        array $reasons = [],
    ): array {
        return compact('decision', 'metrics', 'reasons');
    }

    /** @return array<string, mixed> */
    private function resolvedSettings(): array
    {
        return $this->settings ?? config('dom_transport');
    }

    /** @param array<string, mixed> $settings */
    private function attributeName(array $settings, string $key, string $default): string
    {
        $name = $settings['chunks'][$key] ?? $default;

        return is_string($name) && $name !== '' ? $name : $default;
    }
}
