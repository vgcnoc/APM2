<?php

return [
    'proxy_enabled' => (bool) env('ONT_REMOTE_PROXY_ENABLED', false),
    'proxy_origin' => env('ONT_REMOTE_PROXY_ORIGIN', 'https://remote.viruzs.net'),
    // Required for direct/public NAS: the source IPv4 actually seen by that router.
    'public_source_ip' => env('ONT_REMOTE_PROXY_PUBLIC_SOURCE_IP'),
    'max_bytes' => 8 * 1024 * 1024,
];
