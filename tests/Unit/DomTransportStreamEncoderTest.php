<?php

use App\Support\DomTransport\Stream\DomTransportStreamEncoder;

function domStreamEncoder(int $maxFrameBytes = 73_728): DomTransportStreamEncoder
{
    return new DomTransportStreamEncoder([
        'stream' => ['version' => 1, 'max_frame_bytes' => $maxFrameBytes],
        'chunks' => ['hard_packet_bytes' => 65_536, 'max_packets' => 100],
    ]);
}

it('prefixes compact MessagePack metadata with its network-order length', function () {
    $encoder = domStreamEncoder();

    $frame = $encoder->meta('request-1', 240, 10, 'explicit-boundary-greedy-v1');
    $decoded = $encoder->decode($frame);

    expect(unpack('Nlength', substr($frame, 0, 4))['length'])->toBe(strlen($frame) - 4)
        ->and($decoded)->toBe([DomTransportStreamEncoder::META, 1, 'request-1', 240, 10, 'explicit-boundary-greedy-v1']);
});

it('encodes compressed payload bytes as MessagePack binary', function () {
    $encoder = domStreamEncoder();
    $payload = "\x1f\x8b\x08\x00binary";
    $packet = [
        'id' => 'packet-1',
        'container_id' => 'pos-products',
        'first_item' => 0,
        'item_count' => 2,
        'source_bytes' => 120,
        'payload_bytes' => strlen($payload),
        'encoding' => 'gzip',
        'content_type' => 'text/html; charset=UTF-8',
        'payload' => $payload,
    ];

    $decoded = $encoder->decode($encoder->packet($packet, 0, 3));

    expect($decoded[0])->toBe(DomTransportStreamEncoder::PACKET)
        ->and($decoded[1])->toBe(0)
        ->and($decoded[3])->toBe('pos-products')
        ->and($decoded[9])->toBe($payload);
});

it('rejects oversized and malformed frames before decoding', function () {
    $encoder = domStreamEncoder(8);

    expect(fn () => $encoder->meta('request-too-long', 1, 1, 'v1'))
        ->toThrow(DomainException::class, 'exceeds configured byte limit')
        ->and(fn () => domStreamEncoder()->decode(pack('N', 9).'short'))
        ->toThrow(DomainException::class, 'length mismatch');
});

it('rejects invalid packet order payload length and decoded size', function () {
    $packet = [
        'id' => 'packet-1',
        'container_id' => 'pos-products',
        'first_item' => 0,
        'item_count' => 1,
        'source_bytes' => 1,
        'payload_bytes' => 2,
        'encoding' => 'identity',
        'content_type' => 'text/html',
        'payload' => 'x',
    ];

    expect(fn () => domStreamEncoder()->packet($packet, 1, 1))
        ->toThrow(DomainException::class, 'sequence is invalid');

    expect(fn () => domStreamEncoder()->packet($packet, 0, 1))
        ->toThrow(DomainException::class, 'payload length mismatch');

    $packet['payload_bytes'] = 1;
    $packet['source_bytes'] = 65_537;

    expect(fn () => domStreamEncoder()->packet($packet, 0, 1))
        ->toThrow(DomainException::class, 'Decoded DOM stream packet exceeds');
});

it('rejects invalid metadata and excessive packet counts', function () {
    expect(fn () => domStreamEncoder()->meta('', 1, 1, 'v1'))
        ->toThrow(DomainException::class, 'metadata is invalid')
        ->and(fn () => domStreamEncoder()->meta('request-1', 1, 101, 'v1'))
        ->toThrow(DomainException::class, 'packet count exceeds configured limit');
});
