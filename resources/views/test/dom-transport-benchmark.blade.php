<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DOM Transport Benchmark</title>
    @vite(['resources/css/app.css', 'resources/js/domTransport/benchmark-page.js'])
</head>
<body class="bg-zinc-950 p-4 text-zinc-100 md:p-8">
<main class="mx-auto max-w-7xl space-y-6">
    <header class="space-y-2">
        <h1 class="text-2xl font-semibold">DOM Transport Benchmark</h1>
        <p class="text-sm text-zinc-400">
            手動、本機、零額外 HTTP。Case：<strong class="text-zinc-200">{{ $case }}</strong>；來源 {{ number_format($payloads['sourceBytes']) }} bytes；{{ number_format($payloads['chunkCount']) }} chunks。
        </p>
        <p class="text-xs text-amber-300">5MB/10MB 會大量使用 CPU 與記憶體。建議 DevTools CPU 4×/6× throttling，iterations 先選 1。</p>
        <p class="text-xs text-zinc-400" data-dom-transport-policy>
            Policy：<strong class="text-zinc-200">{{ $transportPolicy['decision'] }}</strong>；
            {{ number_format($transportPolicy['metrics']['elements']) }} elements；
            {{ number_format($transportPolicy['metrics']['nodes']) }} nodes；
            depth {{ number_format($transportPolicy['metrics']['max_depth']) }}
            @if ($transportPolicy['reasons'] !== [])
                ；超限：{{ implode(', ', $transportPolicy['reasons']) }}
            @endif
        </p>
    </header>

    <nav class="flex flex-wrap gap-2" aria-label="Benchmark corpus">
        @foreach ($cases as $availableCase)
            <a
                class="rounded px-3 py-2 text-sm {{ $availableCase === $case ? 'bg-blue-600' : 'bg-zinc-800 hover:bg-zinc-700' }}"
                href="{{ route('test.dom-transport-benchmark', ['case' => $availableCase]) }}"
            >{{ $availableCase }}</a>
        @endforeach
    </nav>

    <section class="space-y-3 rounded-lg border border-zinc-800 bg-zinc-900 p-4" aria-labelledby="benchmark-controls">
        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label class="mb-1 block text-xs text-zinc-400" for="benchmark-iterations">Iterations</label>
                <select class="rounded bg-zinc-800 px-3 py-2" id="benchmark-iterations" data-benchmark-iterations>
                    <option value="1">1</option>
                    <option value="3">3</option>
                    <option value="10">10</option>
                    <option value="30">30</option>
                </select>
            </div>
            <button class="rounded bg-emerald-600 px-4 py-2 font-medium disabled:opacity-50" type="button" data-benchmark-run-all>
                Run all formats
            </button>
            <button class="rounded bg-zinc-700 px-4 py-2 font-medium disabled:opacity-50" type="button" data-benchmark-clear>
                Clear sandbox
            </button>
        </div>

        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3" id="benchmark-controls">
            @foreach ([
                'raw-html' => 'Raw HTML',
                'minified-html' => 'Minified HTML',
                'flat-json' => 'Flat JSON',
                'flat-msgpack' => 'Flat MessagePack',
                'dict-msgpack' => 'Dictionary MessagePack',
                'chunk-msgpack' => 'Chunk MessagePack',
                'chunk-progressive' => 'Chunk Progressive',
            ] as $format => $label)
                <button class="rounded border border-zinc-700 bg-zinc-800 px-3 py-2 text-left text-sm hover:bg-zinc-700 disabled:opacity-50" type="button" data-benchmark-format="{{ $format }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="space-y-1" aria-live="polite">
            <div class="flex justify-between text-xs text-zinc-400">
                <span data-benchmark-status>尚未執行。</span>
                <span data-benchmark-progress-text>0%</span>
            </div>
            <progress class="h-2 w-full accent-emerald-500" max="100" value="0" data-benchmark-progress></progress>
        </div>
        <p class="hidden rounded bg-red-950 p-3 text-sm text-red-200" role="alert" data-benchmark-error></p>
    </section>

    <section class="overflow-x-auto rounded-lg border border-zinc-800" aria-labelledby="result-title">
        <h2 class="bg-zinc-900 px-4 py-3 font-medium" id="result-title">Measured result</h2>
        <table class="min-w-full text-left text-xs">
            <thead class="bg-zinc-900 text-zinc-400">
            <tr>
                <th class="px-3 py-2">Format</th>
                <th class="px-3 py-2">Payload bytes</th>
                <th class="px-3 py-2">Decode p50/p95</th>
                <th class="px-3 py-2">Build p50/p95</th>
                <th class="px-3 py-2">Mount+layout p50</th>
                <th class="px-3 py-2">First paint p50</th>
                <th class="px-3 py-2">Complete p50/p95</th>
                <th class="px-3 py-2">Max sync block</th>
                <th class="px-3 py-2">Long tasks</th>
                <th class="px-3 py-2">Heap Δ</th>
                <th class="px-3 py-2">Semantic</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-zinc-800 bg-zinc-950" data-benchmark-results>
            <tr data-empty-result><td class="px-3 py-4 text-zinc-500" colspan="11">No result.</td></tr>
            </tbody>
        </table>
    </section>

    <section class="space-y-2" aria-labelledby="sandbox-title">
        <div class="flex items-center justify-between">
            <h2 class="font-medium" id="sandbox-title">Live DOM sandbox</h2>
            <span class="text-xs text-zinc-500" data-benchmark-node-count>0 elements</span>
        </div>
        <div
            class="h-[28rem] overflow-auto rounded-lg border border-zinc-700 bg-white p-4 text-zinc-950"
            style="contain: layout paint style;"
            data-benchmark-sandbox
        ></div>
    </section>
</main>

<script id="dom-benchmark-payloads" type="application/json">{!! json_encode($payloads, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
</body>
</html>
