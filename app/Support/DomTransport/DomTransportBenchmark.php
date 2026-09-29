<?php

namespace App\Support\DomTransport;

use App\Support\HtmlMinifier;
use RuntimeException;
use Symfony\Component\Process\Process;

class DomTransportBenchmark
{
    /** @var list<string> */
    private const LARGE_CASES = ['1mb-warehouse', '5mb-warehouse', '10mb-warehouse'];

    public function __construct(private readonly DomTransportCodec $codec) {}

    /** @return list<string> */
    public function caseNames(): array
    {
        return [
            'blade-form',
            '1k',
            '10k',
            '50k',
            '250k',
            '1mb-warehouse',
            '5mb-warehouse',
            '10mb-warehouse',
            'deep-80',
            'wide-table',
            'attribute-heavy',
            'text-heavy',
        ];
    }

    public function htmlForCase(string $caseName): string
    {
        return match ($caseName) {
            'blade-form' => view('partials.test.spec1.form')->render(),
            '1k' => $this->sizedHtml(1_024),
            '10k' => $this->sizedHtml(10_240),
            '50k' => $this->sizedHtml(51_200),
            '250k' => $this->sizedHtml(256_000),
            '1mb-warehouse' => $this->warehouseHtml(1_048_576),
            '5mb-warehouse' => $this->warehouseHtml(5_242_880),
            '10mb-warehouse' => $this->warehouseHtml(10_485_760),
            'deep-80' => str_repeat('<section class="depth" data-state-bind="level">', 80)
                .'deep leaf'
                .str_repeat('</section>', 80),
            'wide-table' => '<table><tbody>'.str_repeat(
                '<tr data-key="sku-42"><td>SKU-42</td><td class="number">128</td><td><input name="quantity" value="3" required></td></tr>',
                250,
            ).'</tbody></table>',
            'attribute-heavy' => str_repeat(
                '<input class="field compact" type="text" name="sku" value="ABC-001" placeholder="Search SKU" data-linker="inventory.search" data-linker-args="keyword" data-state-bind="keyword" aria-label="Product search" autocomplete="off">',
                250,
            ),
            'text-heavy' => str_repeat(
                '<p>Warehouse transfer explanation: 中文內容 must retain spaces, escaping &amp; semantic text boundaries.</p>',
                500,
            ),
            default => throw new RuntimeException("Unknown benchmark case: {$caseName}"),
        };
    }

    /**
     * @return array<string, array{payload: string, encode_ms: list<float>, peak_bytes: int}>
     */
    public function representations(string $html, int $iterations): array
    {
        $builders = [
            'raw-html' => fn (): string => $html,
            'minified-html' => fn (): string => HtmlMinifier::compress($html),
            'nested-json' => fn (): string => json_encode(
                $this->codec->nested($html, false),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ),
            'flat-json' => fn (): string => json_encode(
                $this->codec->flat($html, false),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ),
            'flat-msgpack' => fn (): string => $this->codec->messagePack($this->codec->flat($html, false)),
            'dict-msgpack' => fn (): string => $this->codec->messagePack($this->codec->dictionaryPayload($html)),
            'chunk-msgpack' => fn (): string => $this->codec->messagePack($this->codec->chunked($html)),
        ];
        $results = [];

        foreach ($builders as $name => $builder) {
            $times = [];
            $payload = '';
            $peakBytes = 0;

            $builder();
            for ($iteration = 0; $iteration < max(1, $iterations); $iteration++) {
                gc_collect_cycles();
                memory_reset_peak_usage();
                $startMemory = memory_get_usage();
                $start = hrtime(true);
                $payload = $builder();
                $times[] = (hrtime(true) - $start) / 1_000_000;
                $peakBytes = max($peakBytes, memory_get_peak_usage() - $startMemory);
            }

            $results[$name] = ['payload' => $payload, 'encode_ms' => $times, 'peak_bytes' => $peakBytes];
        }

        return $results;
    }

    /**
     * @return list<array<string, int|float|string>>
     */
    public function run(array $caseNames, int $iterations = 10, bool $withBrotli = true): array
    {
        $selected = $caseNames === []
            ? array_values(array_diff($this->caseNames(), self::LARGE_CASES))
            : array_values(array_intersect($this->caseNames(), $caseNames));

        if ($selected === []) {
            throw new RuntimeException('No matching benchmark cases.');
        }

        $rows = [];
        foreach ($selected as $caseName) {
            $html = $this->htmlForCase($caseName);
            foreach ($this->representations($html, $iterations) as $representation => $data) {
                $encodeP50 = $this->percentile($data['encode_ms'], 0.50);
                $encodeP95 = $this->percentile($data['encode_ms'], 0.95);

                foreach ($this->compressions($data['payload'], $withBrotli) as $compression => $compressed) {
                    $networkBytes = strlen($compressed['payload']);
                    $rows[] = [
                        'case' => $caseName,
                        'representation' => $representation,
                        'compression' => $compression,
                        'source_bytes' => strlen($html),
                        'encoded_bytes' => strlen($data['payload']),
                        'wire_bytes' => $networkBytes,
                        'ratio' => round($networkBytes / max(1, strlen($html)), 4),
                        'encode_p50_ms' => round($encodeP50, 4),
                        'encode_p95_ms' => round($encodeP95, 4),
                        'compress_ms' => round($compressed['milliseconds'], 4),
                        'peak_bytes' => $data['peak_bytes'],
                        'wifi_total_ms' => round($encodeP50 + $compressed['milliseconds'] + 20 + ($networkBytes * 8 / 100_000_000 * 1000), 3),
                        '4g_total_ms' => round($encodeP50 + $compressed['milliseconds'] + 80 + ($networkBytes * 8 / 10_000_000 * 1000), 3),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return array<string, array<string, int>|int|string>
     */
    public function browserPayloads(string $html): array
    {
        $flat = $this->codec->flat($html, false);
        $flatJson = json_encode($flat, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $flatPacked = $this->codec->messagePack($flat);
        $flatPackedBytes = strlen($flatPacked);
        $flatMessagePack = base64_encode($flatPacked);
        unset($flat, $flatPacked);

        $dictionaryPayload = $this->codec->dictionaryPayload($html);
        $dictionaryPacked = $this->codec->messagePack($dictionaryPayload);
        $dictionaryPackedBytes = strlen($dictionaryPacked);
        $dictionaryMessagePack = base64_encode($dictionaryPacked);
        unset($dictionaryPayload, $dictionaryPacked);

        $chunked = $this->codec->chunked($html);
        $chunkCount = count($chunked['chunks']);
        $chunkPacked = $this->codec->messagePack($chunked);
        $chunkPackedBytes = strlen($chunkPacked);
        $chunkMessagePack = base64_encode($chunkPacked);
        unset($chunked, $chunkPacked);

        $minifiedHtml = HtmlMinifier::compress($html);

        return [
            'sourceBytes' => strlen($html),
            'chunkCount' => $chunkCount,
            'payloadBytes' => [
                'raw-html' => strlen($html),
                'minified-html' => strlen($minifiedHtml),
                'flat-json' => strlen($flatJson),
                'flat-msgpack' => $flatPackedBytes,
                'dict-msgpack' => $dictionaryPackedBytes,
                'chunk-msgpack' => $chunkPackedBytes,
                'chunk-progressive' => $chunkPackedBytes,
            ],
            'rawHtml' => $html,
            'minifiedHtml' => $minifiedHtml,
            'flatJson' => $flatJson,
            'flatMessagePack' => $flatMessagePack,
            'dictionaryMessagePack' => $dictionaryMessagePack,
            'chunkMessagePack' => $chunkMessagePack,
        ];
    }

    /** @return array<string, array{payload: string, milliseconds: float}> */
    private function compressions(string $payload, bool $withBrotli): array
    {
        $start = hrtime(true);
        $gzip = gzencode($payload, 6);
        $results = [
            'none' => ['payload' => $payload, 'milliseconds' => 0.0],
            'gzip-6' => [
                'payload' => $gzip === false ? $payload : $gzip,
                'milliseconds' => (hrtime(true) - $start) / 1_000_000,
            ],
        ];

        $brotliPath = $this->brotliPath();
        if (! $withBrotli || $brotliPath === null) {
            return $results;
        }

        foreach ([4, 6, 11] as $quality) {
            $start = hrtime(true);
            $results["brotli-{$quality}"] = [
                'payload' => $this->brotli($brotliPath, $payload, $quality),
                'milliseconds' => (hrtime(true) - $start) / 1_000_000,
            ];
        }

        return $results;
    }

    private function brotli(string $brotliPath, string $payload, int $quality): string
    {
        $process = new Process([$brotliPath, "--quality={$quality}", '--stdout']);
        $process->setInput($payload);
        $process->mustRun();

        return $process->getOutput();
    }

    private function brotliPath(): ?string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $candidate = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'brotli';
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param list<float> $values */
    private function percentile(array $values, float $percentile): float
    {
        sort($values, SORT_NUMERIC);
        $index = (int) ceil($percentile * count($values)) - 1;

        return $values[max(0, $index)];
    }

    private function sizedHtml(int $targetBytes): string
    {
        $row = '<div class="stock-row flex gap-2" data-key="SKU-42"><label>SKU</label><input name="sku" value="ABC-001" required><span class="quantity">128</span></div>';
        $html = str_repeat($row, (int) ceil($targetBytes / strlen($row)));

        return substr($html, 0, strrpos(substr($html, 0, $targetBytes), '</div>') + 6);
    }

    private function warehouseHtml(int $targetBytes): string
    {
        $html = '<section class="warehouse-transfer-grid" aria-label="Warehouse transfer requests" data-dom-chunk-container="warehouse-transfers">';

        for ($index = 1; strlen($html) < $targetBytes; $index++) {
            $sourceWarehouse = ($index % 47) + 1;
            $destinationWarehouse = (($index * 13) % 47) + 1;
            $sku = sprintf('SKU-%08d-%s', $index, substr(hash('sha256', "sku-{$index}"), 0, 12));
            $note = substr(hash('sha256', "transfer-note-{$index}"), 0, 32);

            $html .= sprintf(
                '<article class="transfer-card grid gap-3" data-key="transfer-%1$d-%2$s" data-dom-chunk-item><header><h3>Transfer request %1$d</h3><span class="status">draft-%3$d</span></header><label>Source warehouse<select name="source_%1$d"><option value="%4$d" selected>Warehouse %4$d</option></select></label><label>Destination warehouse<select name="destination_%1$d"><option value="%5$d" selected>Warehouse %5$d</option></select></label><label>Product<input name="sku_%1$d" value="%2$s" autocomplete="off" data-linker="inventory.search" data-linker-args="keyword"></label><label>Quantity<input type="number" name="quantity_%1$d" value="%6$d" min="1" max="%7$d" required></label><p data-state-text="availability">Available %7$d units; batch %8$s</p><button type="button" data-linker="transfer.validate" data-linker-args="source,destination,sku,quantity">Validate request %1$d</button></article>',
                $index,
                $sku,
                $index % 5,
                $sourceWarehouse,
                $destinationWarehouse,
                ($index % 80) + 1,
                ($index % 900) + 100,
                $note,
            );
        }

        return $html.'</section>';
    }
}
