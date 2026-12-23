<?php

return [
    // Optional explicit collector IPv4 hosts (also preserves access for other trusted SNMP collectors).
    'collector_addresses' => array_values(array_filter(array_map('trim', explode(',', (string) env('NOC_SNMP_COLLECTOR_IPS', ''))))),
    'timeout_us' => 500000,
    'worker_timeout' => 10,
    'concurrency' => 8,
    'fresh_seconds' => 40,
    'max_interfaces' => 64,
];
