<?php

namespace App\Services;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\Router;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;

class InstantExternalMigrationService
{
    public function __construct(
        protected RouterOsApiClient $routerOs,
        protected RadiusService $radius
    ) {}

    /**
     * Deteksi apakah password yang dikembalikan RouterOS tersensor (***** karena policy `sensitive` belum aktif)
     */
    public static function isMaskedRouterOsPassword(?string $password): bool
    {
        $trimmed = trim((string) $password);
        return $trimmed !== '' && (bool) preg_match('/^\*{3,}$/', $trimmed);
    }

    /**
     * Ambil nama grup user API di RouterOS (opsional, untuk memberi perintah perbaikan policy `sensitive` yang akurat)
     */
    protected function detectRouterOsApiGroup(string $apiUsername): string
    {
        try {
            $res = $this->routerOs->command('/user/print', ['.proplist' => 'name,group']);
            foreach ($res['rows'] ?? [] as $u) {
                if (strcasecmp(trim((string) ($u['name'] ?? '')), trim($apiUsername)) === 0) {
                    $grp = trim((string) ($u['group'] ?? ''));
                    if ($grp !== '') {
                        return $grp;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Abaikan jika router tidak mengizinkan /user/print atau pada mock client
        }

        return 'VIZBILL-API';
    }

    /**
     * Ekstrak nomor WA/HP & nama pelanggan dari komentar MikroTik (misal: "Budi Santoso - 081234567890 - Blok A2")
     */
    public static function parseCommentMeta(?string $comment, string $fallbackName = ''): array
    {
        $raw = trim((string) $comment);
        $phone = '';
        if ($raw !== '' && preg_match('/(\+?628|08)[0-9\-\s]{7,15}/', $raw, $m)) {
            $digits = preg_replace('/\D/', '', $m[0]);
            if (str_starts_with($digits, '62')) {
                $digits = '0' . substr($digits, 2);
            }
            $phone = $digits;
            $rawWithoutPhone = trim(str_replace($m[0], '', $raw), " -|,;/\t\n\r");
        } else {
            $rawWithoutPhone = $raw;
        }

        $name = $rawWithoutPhone !== '' ? preg_replace('/\s{2,}/', ' ', $rawWithoutPhone) : $fallbackName;
        $name = trim(mb_substr((string) $name, 0, 120));

        return [
            'name' => $name !== '' ? $name : $fallbackName,
            'phone' => $phone,
            'notes' => $raw,
        ];
    }

    /**
     * Ambil angka Mbps utama dari string rate-limit MikroTik (misal: "10M/10M" -> 10, "512k/2M" -> 2)
     */
    public static function parseSpeedMbps(?string $rateLimit): int
    {
        $raw = trim((string) $rateLimit);
        if ($raw === '') {
            return 10;
        }
        if (preg_match_all('/(\d+(?:\.\d+)?)\s*([kmgKMG])?/', $raw, $matches, PREG_SET_ORDER)) {
            $maxMbps = 0.0;
            foreach ($matches as $m) {
                $num = (float) $m[1];
                $unit = strtolower($m[2] ?? 'm');
                $mbps = match ($unit) {
                    'g' => $num * 1000,
                    'k' => $num / 1000,
                    default => $num,
                };
                if ($mbps > $maxMbps) {
                    $maxMbps = $mbps;
                }
            }
            return max(1, (int) round($maxMbps));
        }
        return 10;
    }

    /**
     * Resolve kredensial router dari Router terdaftar atau input manual
     */
    public function resolveRouterConnection(array $input, ?int $targetCompanyId = null): array
    {
        if (!empty($input['router_id'])) {
            $router = Router::withoutGlobalScopes()->with('nas')->findOrFail((int) $input['router_id']);
            if ($targetCompanyId !== null && (int) ($router->company_id ?: 1) !== $targetCompanyId) {
                throw new RuntimeException("Router '{$router->name}' tidak terdaftar pada perusahaan tujuan migrasi.");
            }
            $nas = $router->nas;
            $host = $nas?->apiHost();
            $user = $nas?->api_user;
            $pass = $nas?->api_password;
            $port = (int) ($router->api_port ?: 8728);
            if (!$host || !$user || $pass === null) {
                throw new RuntimeException("Router '{$router->name}' belum memiliki IP NAS / kredensial API lengkap.");
            }
            return ['host' => $host, 'port' => $port, 'username' => $user, 'password' => (string) $pass, 'label' => $router->name];
        }

        $host = trim((string) ($input['host'] ?? ''));
        $port = (int) ($input['port'] ?? 8728);
        $user = trim((string) ($input['username'] ?? ''));
        $pass = (string) ($input['password'] ?? '');
        if ($host === '' || $user === '') {
            throw new RuntimeException('IP/Host Router dan Username API MikroTik wajib diisi.');
        }
        return ['host' => $host, 'port' => $port ?: 8728, 'username' => $user, 'password' => $pass, 'label' => $host];
    }

    /**
     * Scan PPPoE / Hotspot langsung dari router MikroTik
     */
    public function scanMikrotik(int $targetCompanyId, array $connInput, string $mode = 'pppoe'): array
    {
        $conn = $this->resolveRouterConnection($connInput, $targetCompanyId);

        return Company::scoped($targetCompanyId, function () use ($conn, $mode) {
            $existingPackages = InternetPackage::get(['id', 'name', 'price', 'rate_limit'])->keyBy(fn ($p) => strtolower(trim($p->name)));
            $existingVoucherProfiles = VoucherProfile::get(['id', 'name', 'price', 'limit_rate'])->keyBy(fn ($p) => strtolower(trim($p->name)));

            $this->routerOs->connect($conn['host'], $conn['port'], $conn['username'], $conn['password'], 8.0);
            try {
                if ($mode === 'hotspot') {
                    $profRes = $this->routerOs->command('/ip/hotspot/user/profile/print', ['.proplist' => 'name,rate-limit,shared-users,session-timeout']);
                    $userRes = $this->routerOs->command('/ip/hotspot/user/print', ['.proplist' => '.id,name,password,profile,comment,disabled,uptime']);

                    $profiles = [];
                    foreach ($profRes['rows'] ?? [] as $p) {
                        $pName = trim((string) ($p['name'] ?? ''));
                        if ($pName === '') {
                            continue;
                        }
                        $matched = $existingVoucherProfiles->get(strtolower($pName));
                        $profiles[$pName] = [
                            'name' => $pName,
                            'rate_limit' => (string) ($p['rate-limit'] ?? '5M/5M'),
                            'duration' => (string) ($p['session-timeout'] ?? '1 Hari') ?: '1 Hari',
                            'matched_id' => $matched?->id,
                            'price' => $matched ? (int) $matched->price : 5000,
                            'count' => 0,
                        ];
                    }

                    $rows = [];
                    $activeCount = 0;
                    $disabledCount = 0;
                    $maskedPasswordCount = 0;
                    foreach ($userRes['rows'] ?? [] as $u) {
                        $username = trim((string) ($u['name'] ?? ''));
                        if ($username === '' || $username === 'default-trial') {
                            continue;
                        }
                        $profileName = trim((string) ($u['profile'] ?? 'default')) ?: 'default';
                        if (!isset($profiles[$profileName])) {
                            $matched = $existingVoucherProfiles->get(strtolower($profileName));
                            $profiles[$profileName] = [
                                'name' => $profileName,
                                'rate_limit' => '5M/5M',
                                'duration' => '1 Hari',
                                'matched_id' => $matched?->id,
                                'price' => $matched ? (int) $matched->price : 5000,
                                'count' => 0,
                            ];
                        }
                        $profiles[$profileName]['count']++;

                        $isDisabled = in_array(strtolower((string) ($u['disabled'] ?? 'false')), ['true', 'yes', '1'], true);
                        $hasUptime = !empty($u['uptime']) && $u['uptime'] !== '0s';
                        $status = $isDisabled ? 'expired' : ($hasUptime ? 'used' : 'unused');
                        if ($isDisabled) {
                            $disabledCount++;
                        } else {
                            $activeCount++;
                        }

                        $rawPassword = (string) ($u['password'] ?? $username);
                        $isMasked = self::isMaskedRouterOsPassword($rawPassword);
                        if ($isMasked) {
                            $maskedPasswordCount++;
                        }

                        $rows[] = [
                            'username' => $username,
                            'password' => $rawPassword,
                            'password_masked' => $isMasked,
                            'password_length' => strlen($rawPassword),
                            'profile' => $profileName,
                            'comment' => (string) ($u['comment'] ?? ''),
                            'status' => $status,
                            'disabled' => $isDisabled,
                        ];
                    }

                    $apiGroup = $maskedPasswordCount > 0 ? $this->detectRouterOsApiGroup($conn['username']) : null;
                    $fixCmd = $apiGroup
                        ? "/user group set [find name=\"{$apiGroup}\"] policy=read,write,api,test,sensitive"
                        : null;

                    return [
                        'mode' => 'hotspot',
                        'router_label' => $conn['label'],
                        'profiles' => array_values($profiles),
                        'rows' => $rows,
                        'masked_passwords_count' => $maskedPasswordCount,
                        'api_user_group' => $apiGroup,
                        'fix_command' => $fixCmd,
                        'stats' => [
                            'total' => count($rows),
                            'active' => $activeCount,
                            'disabled' => $disabledCount,
                            'profiles_count' => count($profiles),
                            'masked_passwords' => $maskedPasswordCount,
                        ],
                    ];
                }

                // Mode PPPoE Secrets
                $profRes = $this->routerOs->command('/ppp/profile/print', ['.proplist' => 'name,rate-limit,local-address,remote-address']);
                $secretRes = $this->routerOs->command('/ppp/secret/print', ['.proplist' => '.id,name,password,service,profile,comment,disabled,remote-address,caller-id']);
                $activeRes = $this->routerOs->command('/ppp/active/print', ['.proplist' => 'name,address,caller-id,uptime']);

                $activeMap = [];
                foreach ($activeRes['rows'] ?? [] as $a) {
                    $aName = trim((string) ($a['name'] ?? ''));
                    if ($aName !== '') {
                        $activeMap[$aName] = $a;
                    }
                }

                $profiles = [];
                foreach ($profRes['rows'] ?? [] as $p) {
                    $pName = trim((string) ($p['name'] ?? ''));
                    if ($pName === '') {
                        continue;
                    }
                    $matched = $existingPackages->get(strtolower($pName));
                    $profiles[$pName] = [
                        'name' => $pName,
                        'rate_limit' => (string) ($p['rate-limit'] ?? ''),
                        'matched_id' => $matched?->id,
                        'price' => $matched ? (int) $matched->price : 150000,
                        'count' => 0,
                    ];
                }

                $rows = [];
                $activeCount = 0;
                $disabledCount = 0;
                $onlineCount = 0;
                $maskedPasswordCount = 0;
                foreach ($secretRes['rows'] ?? [] as $s) {
                    $username = trim((string) ($s['name'] ?? ''));
                    if ($username === '') {
                        continue;
                    }
                    $service = strtolower(trim((string) ($s['service'] ?? 'pppoe')));
                    if ($service !== '' && !in_array($service, ['any', 'pppoe'], true)) {
                        continue;
                    }

                    $profileName = trim((string) ($s['profile'] ?? 'default')) ?: 'default';
                    if (!isset($profiles[$profileName])) {
                        $matched = $existingPackages->get(strtolower($profileName));
                        $profiles[$profileName] = [
                            'name' => $profileName,
                            'rate_limit' => '',
                            'matched_id' => $matched?->id,
                            'price' => $matched ? (int) $matched->price : 150000,
                            'count' => 0,
                        ];
                    }
                    $profiles[$profileName]['count']++;

                    $isDisabled = in_array(strtolower((string) ($s['disabled'] ?? 'false')), ['true', 'yes', '1'], true);
                    $isIsolirProfile = str_contains(strtolower($profileName), 'isolir');
                    $status = ($isDisabled || $isIsolirProfile) ? 'isolated' : 'active';
                    if ($status === 'isolated') {
                        $disabledCount++;
                    } else {
                        $activeCount++;
                    }

                    $activeSession = $activeMap[$username] ?? null;
                    if ($activeSession) {
                        $onlineCount++;
                    }

                    $rawPassword = (string) ($s['password'] ?? '');
                    $isMasked = self::isMaskedRouterOsPassword($rawPassword);
                    if ($isMasked) {
                        $maskedPasswordCount++;
                    }

                    $meta = self::parseCommentMeta($s['comment'] ?? '', $username);
                    $rows[] = [
                        'username' => $username,
                        'password' => $rawPassword,
                        'password_masked' => $isMasked,
                        'password_length' => strlen($rawPassword),
                        'profile' => $profileName,
                        'name' => $meta['name'],
                        'phone' => $meta['phone'],
                        'comment' => $meta['notes'],
                        'status' => $status,
                        'disabled' => $isDisabled,
                        'is_online' => (bool) $activeSession,
                        'ip_address' => (string) ($activeSession['address'] ?? ($s['remote-address'] ?? '')),
                        'mac_address' => (string) ($activeSession['caller-id'] ?? ($s['caller-id'] ?? '')),
                    ];
                }

                $apiGroup = $maskedPasswordCount > 0 ? $this->detectRouterOsApiGroup($conn['username']) : null;
                $fixCmd = $apiGroup
                    ? "/user group set [find name=\"{$apiGroup}\"] policy=read,write,api,test,sensitive"
                    : null;

                return [
                    'mode' => 'pppoe',
                    'router_label' => $conn['label'],
                    'profiles' => array_values($profiles),
                    'rows' => $rows,
                    'masked_passwords_count' => $maskedPasswordCount,
                    'api_user_group' => $apiGroup,
                    'fix_command' => $fixCmd,
                    'stats' => [
                        'total' => count($rows),
                        'active' => $activeCount,
                        'disabled' => $disabledCount,
                        'online' => $onlineCount,
                        'profiles_count' => count($profiles),
                        'masked_passwords' => $maskedPasswordCount,
                    ],
                ];
            } finally {
                $this->routerOs->close();
            }
        });
    }

    /**
     * Impor hasil scan MikroTik ke perusahaan mitra target
     */
    public function importMikrotik(int $targetCompanyId, string $mode, array $profilesConfig, array $rows, array $options = []): array
    {
        // Proteksi keras: tolak impor jika MikroTik mengembalikan password tersensor (*****) karena policy `sensitive` belum aktif
        $maskedCount = 0;
        foreach ($rows as $r) {
            if (self::isMaskedRouterOsPassword((string) ($r['password'] ?? ''))) {
                $maskedCount++;
            }
        }
        if ($maskedCount > 0) {
            return [
                'success' => false,
                'masked_passwords_count' => $maskedCount,
                'message' => "Impor dibatalkan! Terdeteksi {$maskedCount} akun dengan password tersensor (*****) dari MikroTik karena user API belum memiliki policy 'sensitive'. Jalankan perintah ini di Terminal Winbox lalu Scan ulang: /user group set [find name=\"VIZBILL-API\"] policy=read,write,api,test,sensitive",
            ];
        }

        $dupMode = ($options['duplicate_mode'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $bypassRadius = filter_var($options['bypass_radius'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $defaultAreaName = trim((string) ($options['default_area'] ?? 'Pusat')) ?: 'Pusat';

        return Company::scoped($targetCompanyId, function () use ($targetCompanyId, $mode, $profilesConfig, $rows, $dupMode, $bypassRadius, $defaultAreaName, $options) {
            if ($mode === 'hotspot') {
                return $this->executeHotspotVoucherImport($targetCompanyId, $profilesConfig, $rows, $dupMode, $bypassRadius);
            }
            return $this->executePppoeCustomerImport($targetCompanyId, $profilesConfig, $rows, $dupMode, $bypassRadius, $defaultAreaName, $options, 'Instant MikroTik Migration');
        });
    }

    /**
     * Parse backup SQL dump dari database FreeRADIUS billing sebelah (radcheck, radusergroup, radgroupreply)
     */
    public function parseFreeRadiusSql(int $targetCompanyId, string $sqlContent): array
    {
        $radchecks = [];
        $userGroups = [];
        $groupReplies = [];

        $extractTuples = static function (string $table, string $sql): array {
            $tuples = [];
            $pattern = '/INSERT\s+(?:IGNORE\s+)?INTO\s+[`"]?' . preg_quote($table, '/') . '[`"]?\s*(?:\(([^)]+)\))?\s*VALUES\s*(.+?);/is';
            if (preg_match_all($pattern, $sql, $stmtMatches, PREG_SET_ORDER)) {
                foreach ($stmtMatches as $stmt) {
                    $cols = [];
                    if (!empty($stmt[1])) {
                        $cols = array_map(fn ($c) => strtolower(trim($c, " `\"'\t\n\r")), explode(',', $stmt[1]));
                    }
                    $valuesBlock = $stmt[2];
                    if (preg_match_all('/\(([^()]*)\)/s', $valuesBlock, $rowMatches)) {
                        foreach ($rowMatches[1] as $tupleStr) {
                            $rawFields = str_getcsv($tupleStr, ',', "'", "\\");
                            $fields = array_map(function ($v) {
                                $t = trim((string) $v);
                                if (strcasecmp($t, 'NULL') === 0) {
                                    return '';
                                }
                                return trim($t, "'\"");
                            }, $rawFields);
                            $tuples[] = ['cols' => $cols, 'fields' => $fields];
                        }
                    }
                }
            }
            return $tuples;
        };

        $mapTuple = static function (array $tuple, array $defaultCols): array {
            $cols = !empty($tuple['cols']) ? $tuple['cols'] : $defaultCols;
            $out = [];
            foreach ($cols as $idx => $col) {
                $out[$col] = $tuple['fields'][$idx] ?? '';
            }
            return $out;
        };

        foreach ($extractTuples('radcheck', $sqlContent) as $t) {
            $r = $mapTuple($t, ['id', 'username', 'attribute', 'op', 'value']);
            $u = trim((string) ($r['username'] ?? ''));
            $attr = strtolower(trim((string) ($r['attribute'] ?? '')));
            if ($u !== '' && in_array($attr, ['cleartext-password', 'user-password', 'password'], true)) {
                $radchecks[$u] = (string) ($r['value'] ?? '');
            }
        }

        foreach ($extractTuples('radusergroup', $sqlContent) as $t) {
            $r = $mapTuple($t, ['id', 'username', 'groupname', 'priority']);
            $u = trim((string) ($r['username'] ?? ''));
            $g = trim((string) ($r['groupname'] ?? ''));
            if ($u !== '' && $g !== '' && !isset($userGroups[$u])) {
                $userGroups[$u] = $g;
            }
        }

        foreach ($extractTuples('radgroupreply', $sqlContent) as $t) {
            $r = $mapTuple($t, ['id', 'groupname', 'attribute', 'op', 'value']);
            $g = trim((string) ($r['groupname'] ?? ''));
            $attr = strtolower(trim((string) ($r['attribute'] ?? '')));
            if ($g !== '' && $attr === 'mikrotik-rate-limit') {
                $groupReplies[$g] = (string) ($r['value'] ?? '');
            }
        }

        return $this->buildFreeRadiusPreview($targetCompanyId, $radchecks, $userGroups, $groupReplies);
    }

    /**
     * Tarik langsung dari database MySQL FreeRADIUS eksternal (Read-Only SELECT)
     */
    public function parseFreeRadiusMysql(int $targetCompanyId, array $dbConfig): array
    {
        $host = trim((string) ($dbConfig['db_host'] ?? ''));
        $port = (int) ($dbConfig['db_port'] ?? 3306);
        $dbName = trim((string) ($dbConfig['db_name'] ?? ''));
        $dbUser = trim((string) ($dbConfig['db_user'] ?? ''));
        $dbPass = (string) ($dbConfig['db_pass'] ?? '');

        if ($host === '' || $dbName === '' || $dbUser === '') {
            throw new RuntimeException('Host, Nama Database, dan Username MySQL FreeRADIUS wajib diisi.');
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_TIMEOUT => 6,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $radchecks = [];
        $stmt = $pdo->query("SELECT username, attribute, value FROM radcheck WHERE LOWER(attribute) IN ('cleartext-password','user-password','password')");
        foreach ($stmt as $r) {
            $u = trim((string) ($r['username'] ?? ''));
            if ($u !== '') {
                $radchecks[$u] = (string) ($r['value'] ?? '');
            }
        }

        $userGroups = [];
        $stmt = $pdo->query("SELECT username, groupname FROM radusergroup ORDER BY priority ASC");
        foreach ($stmt as $r) {
            $u = trim((string) ($r['username'] ?? ''));
            $g = trim((string) ($r['groupname'] ?? ''));
            if ($u !== '' && $g !== '' && !isset($userGroups[$u])) {
                $userGroups[$u] = $g;
            }
        }

        $groupReplies = [];
        $stmt = $pdo->query("SELECT groupname, attribute, value FROM radgroupreply WHERE LOWER(attribute) = 'mikrotik-rate-limit'");
        foreach ($stmt as $r) {
            $g = trim((string) ($r['groupname'] ?? ''));
            if ($g !== '') {
                $groupReplies[$g] = (string) ($r['value'] ?? '');
            }
        }

        $macMap = [];
        try {
            $stmt = $pdo->query("SELECT username, callingstationid, framedipaddress FROM radacct ORDER BY radacctid DESC LIMIT 5000");
            foreach ($stmt as $r) {
                $u = trim((string) ($r['username'] ?? ''));
                if ($u !== '' && !isset($macMap[$u])) {
                    $macMap[$u] = [
                        'mac' => (string) ($r['callingstationid'] ?? ''),
                        'ip' => (string) ($r['framedipaddress'] ?? ''),
                    ];
                }
            }
        } catch (\Throwable $e) {
            // radacct opsional
        }

        return $this->buildFreeRadiusPreview($targetCompanyId, $radchecks, $userGroups, $groupReplies, $macMap);
    }

    /**
     * Impor hasil scan FreeRADIUS ke perusahaan mitra target
     */
    public function importFreeRadius(int $targetCompanyId, array $groupsConfig, array $rows, array $options = []): array
    {
        $dupMode = ($options['duplicate_mode'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $bypassRadius = filter_var($options['bypass_radius'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $defaultAreaName = trim((string) ($options['default_area'] ?? 'Pusat')) ?: 'Pusat';

        return Company::scoped($targetCompanyId, function () use ($targetCompanyId, $groupsConfig, $rows, $dupMode, $bypassRadius, $defaultAreaName, $options) {
            return $this->executePppoeCustomerImport($targetCompanyId, $groupsConfig, $rows, $dupMode, $bypassRadius, $defaultAreaName, $options, 'Instant FreeRADIUS Migration');
        });
    }

    protected function buildFreeRadiusPreview(int $targetCompanyId, array $radchecks, array $userGroups, array $groupReplies, array $macMap = []): array
    {
        return Company::scoped($targetCompanyId, function () use ($radchecks, $userGroups, $groupReplies, $macMap) {
            $existingPackages = InternetPackage::get(['id', 'name', 'price', 'rate_limit'])->keyBy(fn ($p) => strtolower(trim($p->name)));
            $allUsernames = array_values(array_unique(array_merge(array_keys($radchecks), array_keys($userGroups))));

            $groups = [];
            $rows = [];
            $withPassword = 0;

            foreach ($allUsernames as $username) {
                $groupName = $userGroups[$username] ?? 'default';
                $password = $radchecks[$username] ?? '';
                if ($password !== '') {
                    $withPassword++;
                }

                if (!isset($groups[$groupName])) {
                    $matched = $existingPackages->get(strtolower($groupName));
                    $groups[$groupName] = [
                        'name' => $groupName,
                        'rate_limit' => $groupReplies[$groupName] ?? '',
                        'matched_id' => $matched?->id,
                        'price' => $matched ? (int) $matched->price : 150000,
                        'count' => 0,
                    ];
                }
                $groups[$groupName]['count']++;

                $isIsolir = str_contains(strtolower($groupName), 'isolir');
                $rows[] = [
                    'username' => $username,
                    'password' => $password,
                    'profile' => $groupName,
                    'name' => $username,
                    'phone' => '',
                    'status' => $isIsolir ? 'isolated' : 'active',
                    'ip_address' => $macMap[$username]['ip'] ?? '',
                    'mac_address' => $macMap[$username]['mac'] ?? '',
                ];
            }

            return [
                'groups' => array_values($groups),
                'rows' => $rows,
                'stats' => [
                    'total' => count($rows),
                    'with_password' => $withPassword,
                    'groups_count' => count($groups),
                ],
            ];
        });
    }

    /**
     * Pipeline bersama untuk eksekusi impor pelanggan PPPoE (dari MikroTik atau FreeRADIUS)
     */
    protected function executePppoeCustomerImport(
        int $companyId,
        array $profilesConfig,
        array $rows,
        string $dupMode,
        bool $bypassRadius,
        string $defaultAreaName,
        array $options,
        string $auditAction
    ): array {
        $previousMigrationFlags = [Customer::$isMigrating, Customer::$migrationBypassRadius,
            Customer::$migrationBypassCommission, Customer::$migrationBypassWhatsapp];
        Customer::$isMigrating = true;
        Customer::$migrationBypassRadius = $bypassRadius;
        Customer::$migrationBypassCommission = true;
        Customer::$migrationBypassWhatsapp = true;

        try {
            $area = Area::firstOrCreate(['name' => $defaultAreaName], ['company_id' => $companyId]);
            $rawBillingType = $options['billing_type'] ?? 'prabayar';
            $billingType = in_array($rawBillingType, ['prabayar', 'pascabayar'], true) ? $rawBillingType : 'prabayar';
            $rawBillingCycle = $options['billing_cycle'] ?? 'default';
            $billingCycle = in_array($rawBillingCycle, ['default', 'anniversary', 'calendar'], true) ? $rawBillingCycle : 'default';

            $packageByProfile = [];
            foreach ($profilesConfig as $prof) {
                $pName = trim((string) ($prof['name'] ?? ''));
                if ($pName === '') {
                    continue;
                }
                if (!empty($prof['matched_id'])) {
                    $pkg = InternetPackage::find((int) $prof['matched_id']);
                    if ($pkg) {
                        $packageByProfile[$pName] = $pkg;
                        continue;
                    }
                }
                $pkg = InternetPackage::whereRaw('LOWER(name) = ?', [strtolower($pName)])->first();
                if (!$pkg) {
                    $rateLimit = trim((string) ($prof['rate_limit'] ?? ''));
                    $pkg = InternetPackage::create([
                        'company_id' => $companyId,
                        'name' => $pName,
                        'speed_mbps' => self::parseSpeedMbps($rateLimit),
                        'price' => max(0, (int) ($prof['price'] ?? 150000)),
                        'access_mode' => 'pppoe',
                        'rate_limit' => $rateLimit ?: null,
                        'is_active' => true,
                    ]);
                }
                $packageByProfile[$pName] = $pkg;
            }

            $inserted = 0;
            $updated = 0;
            $skipped = 0;
            $syncedCustomers = [];

            DB::transaction(function () use ($companyId, $area, $billingType, $billingCycle, $rows, $dupMode, $packageByProfile, $defaultAreaName, &$inserted, &$updated, &$skipped, &$syncedCustomers, $auditAction) {
                foreach ($rows as $row) {
                    $pppoeUser = trim((string) ($row['username'] ?? ''));
                    if ($pppoeUser === '') {
                        $skipped++;
                        continue;
                    }
                    $profileName = trim((string) ($row['profile'] ?? 'default')) ?: 'default';
                    $pkg = $packageByProfile[$profileName] ?? reset($packageByProfile) ?: null;
                    $pppoePass = (string) ($row['password'] ?? '') ?: '123456';
                    // Preview uses "isolated"; customers.status accepts "suspended", not "isolated".
                    $custStatus = ($row['status'] ?? 'active') === 'isolated' ? 'suspended' : 'active';
                    $custName = trim((string) ($row['name'] ?? '')) ?: $pppoeUser;
                    $custPhone = trim((string) ($row['phone'] ?? '')) ?: ('0800' . substr(preg_replace('/\D/', '', md5($pppoeUser)), 0, 8));

                    $existingOnt = Ont::where('pppoe_user', $pppoeUser)->with('customer')->first();
                    if ($existingOnt && $existingOnt->customer) {
                        if ($dupMode === 'skip') {
                            $skipped++;
                            continue;
                        }
                        $customer = $existingOnt->customer;
                        $customer->update([
                            'name' => $custName,
                            'phone' => $row['phone'] ?: $customer->phone,
                            'package_id' => $pkg?->id ?? $customer->package_id,
                            'base_amount' => $pkg ? $pkg->price : $customer->base_amount,
                            'status' => $custStatus,
                        ]);
                        $incomingPass = (string) ($row['password'] ?? '');
                        $resolvedUpdatePass = ($incomingPass !== '' && !self::isMaskedRouterOsPassword($incomingPass))
                            ? $incomingPass
                            : ($existingOnt->pppoe_password ?: $pppoePass);
                        $existingOnt->update([
                            'pppoe_password' => $resolvedUpdatePass,
                            'mac_address' => DataMigrationService::sanitizeMacAddress($row['mac_address'] ?? null) ?? $existingOnt->mac_address,
                            'status' => 'active',
                        ]);
                        $updated++;
                        $syncedCustomers[] = $customer;
                        continue;
                    }

                    $customer = Customer::create([
                        'company_id' => $companyId,
                        'customer_code' => Customer::generateNextCustomerCode(),
                        'name' => $custName,
                        'phone' => $custPhone,
                        'address' => trim((string) ($row['comment'] ?? '')) ?: $defaultAreaName,
                        'area' => $area->name,
                        'area_id' => $area->id,
                        'package_id' => $pkg?->id,
                        'base_amount' => $pkg?->price ?? 150000,
                        'status' => $custStatus,
                        'service_status' => 'berbayar',
                        'billing_type' => $billingType,
                        'billing_cycle' => $billingCycle,
                        'activation_date' => now()->toDateString(),
                        'is_audited' => true,
                        'notes' => !empty($row['comment']) ? ('Migrasi: ' . $row['comment']) : "Hasil {$auditAction}",
                    ]);

                    Ont::create([
                        'company_id' => $companyId,
                        'customer_id' => $customer->id,
                        'serial_number' => 'MIG-' . strtoupper(Str::random(8)),
                        'mac_address' => DataMigrationService::sanitizeMacAddress($row['mac_address'] ?? null),
                        'pppoe_user' => $pppoeUser,
                        'pppoe_password' => $pppoePass,
                        'access_mode' => 'PPPOE',
                        'status' => 'active',
                    ]);

                    $inserted++;
                    $syncedCustomers[] = $customer;
                }

                AuditLog::createLog(
                    $auditAction,
                    new Customer(),
                    null,
                    'imported',
                    "{$auditAction}: {$inserted} baru, {$updated} diperbarui, {$skipped} dilewati."
                );
            });
        } finally {
            [Customer::$isMigrating, Customer::$migrationBypassRadius,
                Customer::$migrationBypassCommission, Customer::$migrationBypassWhatsapp] = $previousMigrationFlags;
        }

        if (!$bypassRadius && !empty($syncedCustomers)) {
            foreach ($syncedCustomers as $cust) {
                try {
                    $this->radius->syncCustomer($cust);
                } catch (\Throwable $e) {
                    Log::warning("[{$auditAction}] RADIUS sync error for #{$cust->id}: " . $e->getMessage());
                }
            }
        }

        return [
            'success' => true,
            'message' => "{$auditAction} selesai: {$inserted} pelanggan baru, {$updated} diperbarui, {$skipped} dilewati.",
            'summary' => [
                'total' => count($rows),
                'inserted' => $inserted,
                'updated' => $updated,
                'skipped' => $skipped,
            ],
        ];
    }

    /**
     * Pipeline impor Voucher Hotspot dari hasil scan MikroTik
     */
    protected function executeHotspotVoucherImport(int $companyId, array $profilesConfig, array $rows, string $dupMode, bool $bypassRadius): array
    {
        $profileMap = [];
        foreach ($profilesConfig as $prof) {
            $pName = trim((string) ($prof['name'] ?? ''));
            if ($pName === '') {
                continue;
            }
            if (!empty($prof['matched_id'])) {
                $vp = VoucherProfile::find((int) $prof['matched_id']);
                if ($vp) {
                    $profileMap[$pName] = $vp;
                    continue;
                }
            }
            $vp = VoucherProfile::whereRaw('LOWER(name) = ?', [strtolower($pName)])->first();
            if (!$vp) {
                $vp = VoucherProfile::create([
                    'name' => $pName,
                    'price' => max(0, (int) ($prof['price'] ?? 5000)),
                    'duration' => (string) ($prof['duration'] ?? '1 Hari') ?: '1 Hari',
                    'limit_rate' => (string) ($prof['rate_limit'] ?? '5M/5M') ?: '5M/5M',
                    'shared_users' => 1,
                    'is_public_hotspot' => true,
                ]);
            }
            $profileMap[$pName] = $vp;
        }

        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $toSync = [];

        DB::transaction(function () use ($companyId, $profileMap, $rows, $dupMode, &$inserted, &$updated, &$skipped, &$toSync) {
            foreach ($rows as $row) {
                $code = trim((string) ($row['username'] ?? ''));
                if ($code === '') {
                    $skipped++;
                    continue;
                }
                $profileName = trim((string) ($row['profile'] ?? 'default')) ?: 'default';
                $vp = $profileMap[$profileName] ?? reset($profileMap) ?: null;
                if (!$vp) {
                    $skipped++;
                    continue;
                }

                $status = in_array($row['status'] ?? 'unused', ['unused', 'used', 'expired'], true) ? $row['status'] : 'unused';
                $existing = Voucher::where('username', $code)->orWhere('code', $code)->first();
                if ($existing && $dupMode === 'skip') {
                    $skipped++;
                    continue;
                }

                $payload = [
                    'company_id' => $companyId,
                    'voucher_profile_id' => $vp->id,
                    'code' => $code,
                    'username' => $code,
                    'password' => (string) ($row['password'] ?? $code) ?: $code,
                    'sell_price' => (float) $vp->price,
                    'status' => $status,
                    'is_active' => $status !== 'expired',
                    'used_at' => $status === 'used' ? now() : null,
                ];

                if ($existing) {
                    $existing->update($payload);
                    $toSync[] = $existing;
                    $updated++;
                } else {
                    $toSync[] = Voucher::create($payload);
                    $inserted++;
                }
            }

            AuditLog::createLog(
                'Instant MikroTik Hotspot Migration',
                new Voucher(),
                null,
                'imported',
                "Impor Hotspot MikroTik: {$inserted} baru, {$updated} diperbarui, {$skipped} dilewati."
            );
        });

        if (!$bypassRadius && !empty($toSync)) {
            try {
                $this->radius->syncVouchers($toSync);
            } catch (\Throwable $e) {
                Log::warning('[Instant MikroTik Hotspot Migration] RADIUS sync error: ' . $e->getMessage());
            }
        }

        return [
            'success' => true,
            'message' => "Impor Hotspot MikroTik selesai: {$inserted} voucher baru, {$updated} diperbarui, {$skipped} dilewati.",
            'summary' => [
                'total' => count($rows),
                'inserted' => $inserted,
                'updated' => $updated,
                'skipped' => $skipped,
            ],
        ];
    }
}
