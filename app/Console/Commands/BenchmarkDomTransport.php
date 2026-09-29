<?php

namespace App\Console\Commands;

use App\Support\DomTransport\DomTransportBenchmark;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('benchmark:dom-transport {--case=* : Corpus case; 1MB+ cases require explicit selection} {--iterations=10 : Encode iterations} {--no-brotli : Skip local Brotli CLI} {--summary : Show winner per case and compression} {--json : Emit machine-readable JSON}')]
#[Description('Compare offline HTML, JSON, MessagePack, dictionary, chunking, gzip, and Brotli costs')]
class BenchmarkDomTransport extends Command
{
    public function handle(DomTransportBenchmark $benchmark): int
    {
        $iterations = max(1, (int) $this->option('iterations'));
        /** @var list<string> $cases */
        $cases = $this->option('case');
        $rows = $benchmark->run($cases, $iterations, ! $this->option('no-brotli'));

        if ($this->option('json')) {
            $this->line(json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if ($this->option('summary')) {
            $this->table(
                ['case', 'compression', 'fastest format', '4G total', 'smallest format', 'wire bytes'],
                $this->summarize($rows),
            );

            return self::SUCCESS;
        }

        $this->table(
            ['case', 'format', 'compression', 'encoded', 'wire', 'ratio', 'peak', 'encode p50', 'encode p95', 'compress', 'WiFi total', '4G total'],
            array_map(fn (array $row): array => [
                $row['case'],
                $row['representation'],
                $row['compression'],
                $row['encoded_bytes'],
                $row['wire_bytes'],
                $row['ratio'],
                $row['peak_bytes'],
                $row['encode_p50_ms'].' ms',
                $row['encode_p95_ms'].' ms',
                $row['compress_ms'].' ms',
                $row['wifi_total_ms'].' ms',
                $row['4g_total_ms'].' ms',
            ], $rows),
        );

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, int|float|string>>  $rows
     * @return list<array<int, int|float|string>>
     */
    private function summarize(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row['case'].'|'.$row['compression']][] = $row;
        }

        $summary = [];
        foreach ($groups as $group) {
            $fastest = $group;
            usort($fastest, fn (array $left, array $right): int => $left['4g_total_ms'] <=> $right['4g_total_ms']);
            $smallest = $group;
            usort($smallest, fn (array $left, array $right): int => $left['wire_bytes'] <=> $right['wire_bytes']);

            $summary[] = [
                $fastest[0]['case'],
                $fastest[0]['compression'],
                $fastest[0]['representation'],
                $fastest[0]['4g_total_ms'].' ms',
                $smallest[0]['representation'],
                $smallest[0]['wire_bytes'],
            ];
        }

        return $summary;
    }
}
