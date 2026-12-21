#!/bin/sh
# /usr/local/sbin/vizbill-radius-firewall
# Restrict FreeRADIUS UDP 1812/1813 to loopback, OpenVPN (vizvpn0 10.9.0.0/24),
# and registered non-VPN public IPv4 NAS addresses from the FreeRADIUS SQL `nas` table.
set -eu

ipt=/usr/sbin/iptables
ipt_restore=/usr/sbin/iptables-restore
chain=VIZBILL_RADIUS_VPN

# Collect registered non-VPN public IPv4 NAS addresses from FreeRADIUS SQL table
# (graceful fallback if DB is not yet started during early boot)
EXTRA_IPS=$(/usr/bin/php -r '
$envFile = "/var/www/vizbill/.env";
if (!is_readable($envFile)) exit(0);
$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);
    if ($line === "" || $line[0] === "#" || strpos($line, "=") === false) continue;
    [$k, $v] = explode("=", $line, 2);
    $v = trim($v);
    if ((str_starts_with($v, "\"") && str_ends_with($v, "\"")) || (str_starts_with($v, "\x27") && str_ends_with($v, "\x27"))) {
        $v = substr($v, 1, -1);
    }
    $env[trim($k)] = $v;
}
$host = $env["RADIUS_DB_HOST"] ?? $env["DB_HOST"] ?? "127.0.0.1";
$port = $env["RADIUS_DB_PORT"] ?? $env["DB_PORT"] ?? "3306";
$db   = $env["RADIUS_DB_DATABASE"] ?? $env["DB_DATABASE"] ?? "";
$user = $env["RADIUS_DB_USERNAME"] ?? $env["DB_USERNAME"] ?? "";
$pass = $env["RADIUS_DB_PASSWORD"] ?? $env["DB_PASSWORD"] ?? "";
if ($db === "" || $user === "") exit(0);
try {
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass, [PDO::ATTR_TIMEOUT => 3]);
    $rows = $pdo->query("SELECT DISTINCT nasname FROM nas")->fetchAll(PDO::FETCH_COLUMN);
    $ips = [];
    foreach ($rows as $raw) {
        $ip = trim(explode("/", (string) $raw, 2)[0]);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) continue;
        if (str_starts_with($ip, "127.") || str_starts_with($ip, "10.9.0.")) continue;
        $ips[$ip] = true;
    }
    foreach (array_keys($ips) as $ip) {
        echo $ip . "\n";
    }
} catch (Throwable $e) {
    exit(0);
}
' 2>/dev/null || true)

# Build atomic iptables-restore ruleset for VIZBILL_RADIUS_VPN
RULES=$(
    printf "*filter\n"
    printf ":%s - [0:0]\n" "$chain"
    printf -- "-F %s\n" "$chain"
    printf -- "-A %s -i lo -j RETURN\n" "$chain"
    printf -- "-A %s -i vizvpn0 -s 10.9.0.0/24 -j RETURN\n" "$chain"
    for ip in $EXTRA_IPS; do
        case "$ip" in
            *[!0-9.]*|"" ) continue ;;
        esac
        printf -- "-A %s -s %s/32 -j RETURN\n" "$chain" "$ip"
    done
    printf -- "-A %s -j DROP\n" "$chain"
    printf "COMMIT\n"
)

printf "%s\n" "$RULES" | "$ipt_restore" --noflush -w

if ! "$ipt" -w -C INPUT -p udp -m multiport --dports 1812,1813 -j "$chain" 2>/dev/null; then
    "$ipt" -w -I INPUT 1 -p udp -m multiport --dports 1812,1813 -j "$chain"
fi
