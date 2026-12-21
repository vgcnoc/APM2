<?php

// Exact hostname => existing company code. This is operator-managed, not user input.
// Example: COMPANY_DOMAINS='{"dania.viruzs.net":"KHD"}'
return [
    'hosts' => json_decode((string) env('COMPANY_DOMAINS', '{}'), true, 512, JSON_THROW_ON_ERROR),
];
