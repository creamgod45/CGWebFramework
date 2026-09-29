<?php

namespace App\Support\DomTransport\Pos;

use App\Support\DomTransport\DomTransportDecision;
use App\Support\DomTransport\DomTransportFactory;
use App\Support\DomTransport\Stream\DomTransportStreamEncoder;
use DomainException;
use Illuminate\Support\Str;
use Throwable;

class PosCatalogStream
{
    public function __construct(
        private readonly DomTransportFactory $transportFactory,
        private readonly DomTransportStreamEncoder $encoder,
    ) {}

    /**
     * @param  list<array{key: string, sku: string, name: string, category: string, unit: string, available: int, price_cents: int, origin: string, tone: string}>  $products
     * @return iterable<string>
     */
    public function frames(array $products): iterable
    {
        $requestId = (string) Str::uuid();
        $startedAt = hrtime(true);
        $itemsPerPacket = max(1, min(25, (int) config('dom_transport.demo.items_per_packet', 10)));
        $productGroups = array_chunk($products, $itemsPerPacket);
        $algorithm = (string) config('dom_transport.algorithm.name', 'explicit-boundary-greedy-v1');

        try {
            $packetCount = count($productGroups);
            yield $this->encoder->meta($requestId, count($products), $packetCount, $algorithm);

            $checksum = hash_init('crc32b');
            $firstItem = 0;

            foreach ($productGroups as $sequence => $productGroup) {
                if (connection_aborted()) {
                    return;
                }

                $html = view('partials.test.dom-transport-pos.catalog', [
                    'products' => $productGroup,
                ])->render();
                $result = $this->transportFactory->make([
                    'enabled' => true,
                    'inline' => [
                        'max_bytes' => 1,
                        'max_elements' => 1,
                        'max_nodes' => 1,
                        'max_depth' => 1,
                    ],
                ])->prepare($html);

                if ($result->decision !== DomTransportDecision::MarkedChunks || $result->count() !== 1) {
                    throw new DomainException('POS product group did not produce one safe packet.');
                }

                $packet = $result->packets[0];
                $packet['first_item'] = $firstItem;
                $firstItem += count($productGroup);
                hash_update($checksum, $packet['payload']);

                yield $this->encoder->packet($packet, $sequence, $packetCount);
            }

            yield $this->encoder->end(
                $packetCount,
                hash_final($checksum),
                (hrtime(true) - $startedAt) / 1_000_000,
            );
        } catch (Throwable) {
            yield $this->encoder->error($requestId, 'Catalog stream stopped safely.');
        }
    }
}
