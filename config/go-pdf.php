<?php

return [
    'binary' => env('GO_PDF_BINARY'),
    'timeout' => (float) env('GO_PDF_TIMEOUT', 120),
    'temp_path' => storage_path('app/go-pdf/tmp'),
    'default_paper' => 'a4',
    'default_orientation' => 'portrait',
    // Host-wide local semaphore, shared by PHP-FPM, Octane and queue workers.
    'max_concurrent_processes' => 1,
    'lock_path' => storage_path('app/go-pdf/locks'),
    'lock_store' => null, // Optional Laravel cache store with atomic locks (e.g. redis).
    'lock_namespace' => 'go-pdf',
    'resources' => [
        // Runtime defaults remain unset until workload-specific measurements justify tuning.
        'go_memory_limit' => env('GO_PDF_MEMORY_LIMIT'),
        'go_gc' => env('GO_PDF_GOGC'),
        'max_procs' => env('GO_PDF_MAX_PROCS'),
    ],
    'limits' => [
        'input_bytes' => 512 * 1024 * 1024,
        'output_bytes' => 512 * 1024 * 1024,
        'temp_bytes' => 1024 * 1024 * 1024,
        'pages' => 5000,
        'line_bytes' => 1024 * 1024,
        'asset_bytes' => 8 * 1024 * 1024,
        'image_pixels' => 16_000_000,
    ],
    'security' => [
        'allowed_paths' => [public_path(), storage_path('app/go-pdf/assets')],
    ],
    'compression' => true,
];
