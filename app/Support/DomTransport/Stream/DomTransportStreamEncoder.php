<?php

namespace App\Support\DomTransport\Stream;

use DomainException;
use MessagePack\MessagePack;
use MessagePack\Type\Bin;

class DomTransportStreamEncoder
{
    public const META = 0;

    public const PACKET = 1;

    public const END = 2;

    public const ERROR = 3;

    /** @param array<string, mixed>|null $settings */
    public function __construct(private readonly ?array $settings = null) {}

    public function meta(
        string $requestId,
        int $totalItems,
        int $packetCount,
        string $algorithm,
    ): string {
        if ($requestId === '' || $algorithm === '' || $totalItems < 0 || $packetCount < 0) {
            throw new DomainException('DOM stream metadata is invalid.');
        }
        if ($packetCount > $this->maxPackets()) {
            throw new DomainException('DOM stream packet count exceeds configured limit.');
        }

        return $this->frame([
            self::META,
            $this->version(),
            $requestId,
            $totalItems,
            $packetCount,
            $algorithm,
        ]);
    }

    /**
     * @param  array{id: string, container_id: ?string, first_item: int, item_count: int, source_bytes: int, payload_bytes: int, encoding: string, content_type: string, payload: string}  $packet
     */
    public function packet(array $packet, int $sequence, int $totalPackets): string
    {
        if ($sequence < 0 || $totalPackets < 1 || $sequence >= $totalPackets) {
            throw new DomainException('DOM stream packet sequence is invalid.');
        }
        if (strlen($packet['payload']) !== $packet['payload_bytes']) {
            throw new DomainException('DOM stream packet payload length mismatch.');
        }
        if ($packet['source_bytes'] > $this->hardPacketBytes()) {
            throw new DomainException('Decoded DOM stream packet exceeds configured byte limit.');
        }

        return $this->frame([
            self::PACKET,
            $sequence,
            $totalPackets,
            $packet['container_id'],
            $packet['first_item'],
            $packet['item_count'],
            $packet['encoding'],
            $packet['source_bytes'],
            $packet['payload_bytes'],
            new Bin($packet['payload']),
        ]);
    }

    public function end(int $receivedPackets, string $checksum, float $elapsedMilliseconds): string
    {
        return $this->frame([
            self::END,
            $receivedPackets,
            $checksum,
            round($elapsedMilliseconds, 3),
        ]);
    }

    public function error(string $requestId, string $message): string
    {
        return $this->frame([self::ERROR, $requestId, $message]);
    }

    /** @return array<int, mixed> */
    public function decode(string $frame): array
    {
        if (strlen($frame) < 5) {
            throw new DomainException('DOM stream frame is incomplete.');
        }

        $declared = unpack('Nlength', substr($frame, 0, 4));
        $payload = substr($frame, 4);

        if (! is_array($declared) || $declared['length'] !== strlen($payload)) {
            throw new DomainException('DOM stream frame length mismatch.');
        }

        $decoded = MessagePack::unpack($payload);
        if (! is_array($decoded)) {
            throw new DomainException('DOM stream frame must decode to an array.');
        }

        return $decoded;
    }

    /** @param array<int, mixed> $payload */
    private function frame(array $payload): string
    {
        $packed = MessagePack::pack($payload);
        $length = strlen($packed);

        if ($length > $this->maxFrameBytes()) {
            throw new DomainException('DOM stream frame exceeds configured byte limit.');
        }

        return pack('N', $length).$packed;
    }

    private function version(): int
    {
        return max(1, (int) ($this->resolvedSettings()['stream']['version'] ?? 1));
    }

    private function maxFrameBytes(): int
    {
        return max(1, (int) ($this->resolvedSettings()['stream']['max_frame_bytes'] ?? 73_728));
    }

    private function hardPacketBytes(): int
    {
        return max(1, (int) ($this->resolvedSettings()['chunks']['hard_packet_bytes'] ?? 65_536));
    }

    private function maxPackets(): int
    {
        return max(1, (int) ($this->resolvedSettings()['chunks']['max_packets'] ?? 100));
    }

    /** @return array<string, mixed> */
    private function resolvedSettings(): array
    {
        return $this->settings ?? config('dom_transport');
    }
}
