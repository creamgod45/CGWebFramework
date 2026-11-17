<?php

namespace App\Support\DomTransport;

class DomTransportFactory
{
    /** @param array<string, mixed> $overrides */
    public function make(array $overrides = []): DomTransport
    {
        $settings = array_replace_recursive(config('dom_transport'), $overrides);
        $analyzer = new DomTransportAnalyzer;

        return new DomTransport(
            new DomTransportPolicy($analyzer, $settings),
            new DomHtmlChunkPlanner($analyzer, $settings),
            new DomTransportCompressor($settings),
            $settings,
        );
    }
}
