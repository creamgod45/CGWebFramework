<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Experimental transport switch
    |--------------------------------------------------------------------------
    |
    | Disabled by default. Enabling this switch only permits policy selection;
    | callers must still handle every decision explicitly.
    |
    */

    'enabled' => (bool) env('DOM_TRANSPORT_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | HTTP compression
    |--------------------------------------------------------------------------
    |
    | Dynamic HTML uses gzip level 6. Brotli quality 6 is reserved for cached
    | or pre-compressed responses because dynamic Brotli can cost more CPU than
    | its smaller payload saves. Compression starts at one KiB.
    |
    */

    'compression' => [
        'dynamic' => env('DOM_TRANSPORT_COMPRESSION', 'gzip'),
        'gzip_level' => (int) env('DOM_TRANSPORT_GZIP_LEVEL', 6),
        'min_bytes' => (int) env('DOM_TRANSPORT_COMPRESSION_MIN_BYTES', 1_024),
        'brotli_quality' => (int) env('DOM_TRANSPORT_BROTLI_QUALITY', 6),
    ],

    /*
    |--------------------------------------------------------------------------
    | Inline DOM budget
    |--------------------------------------------------------------------------
    |
    | Measurements above roughly 50 KiB / 1,500 elements started producing
    | visible main-thread cost. Payloads inside every limit may use minified
    | HTML. Exceeding any limit requires marked chunks or virtualization.
    |
    */

    'inline' => [
        'max_bytes' => (int) env('DOM_TRANSPORT_INLINE_MAX_BYTES', 51_200),
        'max_elements' => (int) env('DOM_TRANSPORT_INLINE_MAX_ELEMENTS', 1_500),
        'max_nodes' => (int) env('DOM_TRANSPORT_INLINE_MAX_NODES', 2_500),
        'max_depth' => (int) env('DOM_TRANSPORT_INLINE_MAX_DEPTH', 32),
    ],

    /*
    |--------------------------------------------------------------------------
    | Explicit chunk boundaries
    |--------------------------------------------------------------------------
    |
    | Automatic byte/depth cuts are unsafe for tables, selects, forms, and
    | component state. A container and each direct child item must therefore be
    | marked explicitly. The preferred packet target is 32 KiB; one indivisible
    | item may exceed it but never the 64 KiB hard packet limit.
    |
    */

    'chunks' => [
        'container_attribute' => 'data-dom-chunk-container',
        'item_attribute' => 'data-dom-chunk-item',
        'max_packet_bytes' => (int) env('DOM_TRANSPORT_CHUNK_TARGET_BYTES', 32_768),
        'hard_packet_bytes' => (int) env('DOM_TRANSPORT_CHUNK_MAX_BYTES', 65_536),
        'max_packet_elements' => (int) env('DOM_TRANSPORT_CHUNK_MAX_ELEMENTS', 800),
        'items_per_packet' => (int) env('DOM_TRANSPORT_CHUNK_ITEMS', 25),
        'initial_items' => (int) env('DOM_TRANSPORT_INITIAL_ITEMS', 20),
        'max_live_items' => (int) env('DOM_TRANSPORT_MAX_LIVE_ITEMS', 100),
        'max_packets' => (int) env('DOM_TRANSPORT_MAX_PACKETS', 100),
        'overscan_viewports' => (int) env('DOM_TRANSPORT_OVERSCAN_VIEWPORTS', 2),
        'main_thread_budget_ms' => (int) env('DOM_TRANSPORT_MAIN_THREAD_BUDGET_MS', 8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Algorithm contract
    |--------------------------------------------------------------------------
    |
    | Versioned names make benchmark output and future migrations reproducible.
    | The planner greedily fills packets in document order without splitting an
    | item. Missing boundaries require virtualization; hard limits fail closed.
    |
    */

    'algorithm' => [
        'name' => 'explicit-boundary-greedy-v1',
        'missing_boundary' => 'virtualization-required',
        'hard_limit' => 'reject',
        'preserve_item_order' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Binary stream envelope
    |--------------------------------------------------------------------------
    |
    | Each MessagePack frame has a four-byte network-order length prefix. Frame
    | allowance includes the 64 KiB packet plus metadata. Consumers must reject
    | larger frames before allocating or decoding them.
    |
    */

    'stream' => [
        'version' => 1,
        'max_frame_bytes' => (int) env('DOM_TRANSPORT_MAX_FRAME_BYTES', 73_728),
    ],

    /*
    |--------------------------------------------------------------------------
    | Local POS demonstration
    |--------------------------------------------------------------------------
    |
    | Test routes remain local/testing and authenticated. Database inventory is
    | read first; deterministic products fill the corpus without database writes.
    |
    */

    'demo' => [
        'enabled' => (bool) env('DOM_TRANSPORT_POS_DEMO_ENABLED', true),
        'catalog_items' => (int) env('DOM_TRANSPORT_POS_ITEMS', 240),
        'items_per_packet' => (int) env('DOM_TRANSPORT_POS_ITEMS_PER_PACKET', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Hard rejection limits
    |--------------------------------------------------------------------------
    |
    | These limits protect server memory and browser responsiveness. Crossing
    | one means the data source must page/filter before DOM serialization.
    |
    */

    'hard_limits' => [
        'max_source_bytes' => (int) env('DOM_TRANSPORT_MAX_SOURCE_BYTES', 1_048_576),
        'max_elements' => (int) env('DOM_TRANSPORT_MAX_ELEMENTS', 5_000),
        'max_nodes' => (int) env('DOM_TRANSPORT_MAX_NODES', 8_000),
    ],
];
