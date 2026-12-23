<?php

namespace App\Support;

final class NetworkCredentials
{
    // Unlike usernames, passwords must never be trimmed at HTTP/import boundaries.
    public const PASSWORD_FIELDS = [
        'snmp_auth_password', 'snmp_priv_password',
        'pppoe_password', 'password_pppoe', 'pass_pppoe',
        'hotspot_password', 'pass_hotspot', 'password_hotspot',
    ];

    public static function importRow(array $headers, array $values): array
    {
        $row = [];
        foreach ($headers as $index => $field) {
            $value = (string) ($values[$index] ?? '');
            $row[$field] = in_array($field, self::PASSWORD_FIELDS, true) ? $value : trim($value);
        }

        return $row;
    }
}
