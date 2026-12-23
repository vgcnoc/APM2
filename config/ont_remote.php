<?php

return [
    'proxy_enabled' => (bool) env('ONT_REMOTE_PROXY_ENABLED', false),
    'proxy_origin' => env('ONT_REMOTE_PROXY_ORIGIN', 'https://remote.viruzs.net'),
    // Legacy public-proxy egress: retained to detect old VPS-only ACLs during migration.
    // New public NAS remotes are direct; the proxy is used only for configured VPN NAS.
    'public_source_ip' => env('ONT_REMOTE_PROXY_PUBLIC_SOURCE_IP'),
    'max_bytes' => 8 * 1024 * 1024,
];
