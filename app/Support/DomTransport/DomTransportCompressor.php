<?php

namespace App\Support\DomTransport;

use InvalidArgumentException;
use RuntimeException;

class DomTransportCompressor
{
    /**
     * @param  array<string, mixed>|null  $settings
     */
    public function __construct(private readonly ?array $settings = null) {}

    /** @return array{payload: string, encoding: string, source_bytes: int, payload_bytes: int} */
    public function compress(string $payload): array
    {
        $compression = $this->resolvedSettings()['compression'] ?? [];
        $algorithm = $compression['dynamic'] ?? 'gzip';
        $minimumBytes = max(0, (int) ($compression['min_bytes'] ?? 1_024));

        if ($algorithm === 'none' || strlen($payload) < $minimumBytes) {
            return $this->result($payload, $payload, 'identity');
        }

        if ($algorithm !== 'gzip') {
            throw new InvalidArgumentException("Unsupported dynamic DOM compression: {$algorithm}.");
        }

        $level = (int) ($compression['gzip_level'] ?? 6);
        if ($level < 0 || $level > 9) {
            throw new InvalidArgumentException('DOM gzip level must be between 0 and 9.');
        }

        $compressed = gzencode($payload, $level);
        if ($compressed === false) {
            throw new RuntimeException('Unable to gzip DOM transport payload.');
        }

        if (strlen($compressed) >= strlen($payload)) {
            return $this->result($payload, $payload, 'identity');
        }

        return $this->result($payload, $compressed, 'gzip');
    }

    /** @return array{payload: string, encoding: string, source_bytes: int, payload_bytes: int} */
    private function result(string $source, string $payload, string $encoding): array
    {
        return [
            'payload' => $payload,
            'encoding' => $encoding,
            'source_bytes' => strlen($source),
            'payload_bytes' => strlen($payload),
        ];
    }

    /** @return array<string, mixed> */
    private function resolvedSettings(): array
    {
        return $this->settings ?? config('dom_transport');
    }
}
