<?php

namespace App\Services;

use App\Models\Router;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SnmpRouterSettings
{
    public function scriptConfig(Router $router): array
    {
        if ((int) ($router->snmp_port ?: 161) !== 161) {
            throw ValidationException::withMessages(['snmp_port' => 'Agent SNMP RouterOS menggunakan UDP 161. Port khusus melalui NAT harus dikonfigurasi terpisah.']);
        }
        $explicit = config('noc_snmp.collector_addresses', []);
        $candidates = $explicit ?: array_merge([
            config('radius.server_ip'), config('radius.vpn.gateway'), config('radius.vpn.backup.endpoint'),
        ], config('radius.vpn.endpoints', []));
        $collectors = [];
        foreach ($candidates as $candidate) {
            $ip = \App\Support\NasAddress::ip(is_string($candidate) ? $candidate : null);
            if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) continue;
            $first = (int) explode('.', $ip)[0];
            if ($first === 0 || $first === 127 || $first >= 224) continue;
            $collectors[] = $ip;
        }
        $collectors = array_values(array_unique($collectors));
        if (!$collectors) throw ValidationException::withMessages(['snmp_username' => 'Alamat IPv4 kolektor VPS belum tersedia. Atur NOC_SNMP_COLLECTOR_IPS sebelum membuat script SNMP.']);
        try {
            $auth = $router->snmp_auth_password;
            $privacy = $router->snmp_priv_password;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['snmp_auth_password' => 'Simpan ulang kredensial SNMP sebelum membuat script.']);
        }
        if (!$router->snmp_username || !$auth || !$privacy || !$router->snmp_interface) {
            throw ValidationException::withMessages(['snmp_username' => 'Lengkapi pengaturan SNMPv3 pada Edit Router dahulu.']);
        }
        return [
            'enabled' => true, 'username' => $router->snmp_username,
            'auth_protocol' => $router->snmp_auth_protocol ?: 'SHA256',
            'auth_password' => $auth, 'priv_password' => $privacy,
            'interface' => $router->snmp_interface, 'port' => 161, 'collectors' => $collectors,
        ];
    }

    public function validated(Request $request, ?Router $router = null): array
    {
        $values = $request->validate([
            'noc_protocol' => ['sometimes', 'required', 'in:api,snmp'],
            'snmp_port' => ['sometimes', 'required', 'integer', 'between:1,65535'],
            'snmp_username' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.@-]+$/D'],
            'snmp_auth_protocol' => ['sometimes', 'required', 'in:SHA,SHA256'],
            'snmp_auth_password' => ['nullable', 'string', 'min:8', 'max:128', 'not_regex:/[\x00-\x1F\x7F]/'],
            'snmp_priv_password' => ['nullable', 'string', 'min:8', 'max:128', 'not_regex:/[\x00-\x1F\x7F]/'],
            'snmp_interface' => ['nullable', 'string', 'max:128', 'not_regex:/[\x00-\x1F\x7F]/'],
        ]);
        // Blank password inputs preserve existing credentials; never send them back to the browser.
        foreach (['snmp_auth_password', 'snmp_priv_password'] as $field) {
            if (!isset($values[$field]) || $values[$field] === '') unset($values[$field]);
        }
        if (($values['noc_protocol'] ?? $router?->noc_protocol ?? 'api') === 'snmp') {
            $errors = [];
            foreach (['snmp_username', 'snmp_interface', 'snmp_auth_password', 'snmp_priv_password'] as $field) {
                $value = array_key_exists($field, $values) ? $values[$field] : $router?->{$field};
                if ($value === null || $value === '') $errors[$field] = 'Wajib diisi untuk monitoring SNMPv3.';
            }
            if ($errors) throw ValidationException::withMessages($errors);
        }
        return $values;
    }
}
