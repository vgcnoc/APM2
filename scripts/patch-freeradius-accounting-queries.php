<?php

/**
 * Idempotent patcher for FreeRADIUS MySQL accounting queries:
 *   /etc/freeradius/3.0/mods-config/sql/main/mysql/queries.conf
 *
 * Fixes:
 * 1. Prevents `Accounting-On` packets arriving in the same second as `Accounting-Start`
 *    from prematurely closing brand-new sessions as `NAS-Reboot`.
 * 2. Automatically clears premature `acctstoptime` & `acctterminatecause` whenever a NAS
 *    continues sending live `Interim-Update` packets for an active session.
 *
 * Usage (on VPS as root):
 *   sudo php scripts/patch-freeradius-accounting-queries.php
 *   sudo freeradius -C -l stdout && sudo systemctl restart freeradius
 */

$path = $argv[1] ?? '/etc/freeradius/3.0/mods-config/sql/main/mysql/queries.conf';
if (!is_readable($path) || !is_writable($path)) {
    fwrite(STDERR, "ERROR: Cannot read/write {$path}. Run as root.\n");
    exit(1);
}

$backup = $path . '.bak-vizbill-' . date('Ymd');
if (!file_exists($backup)) {
    copy($path, $backup);
}

$content = file_get_contents($path);
$orig = $content;

// 1. Accounting-On race condition guard (only close sessions started > 5s before Accounting-On)
$target1 = 'AND acctstarttime <= ${....event_timestamp}';
$replace1 = 'AND acctstarttime < FROM_UNIXTIME(${....event_timestamp_epoch} - 5)';
if (strpos($content, $target1) !== false) {
    $content = str_replace($target1, $replace1, $content);
    echo "Patched accounting-on query.\n";
} else {
    echo "accounting-on query already patched or custom.\n";
}

// 2. Interim-Update self-healing (clear premature acctstoptime/acctterminatecause)
if (strpos($content, 'acctstoptime    = NULL,') === false) {
    $pattern = '/(acctupdatetime\s*=\s*\$\{\.\.\.\.event_timestamp\},\s*\\\\\r?\n)(\s*)(acctinterval\s*=)/';
    $newContent = preg_replace(
        $pattern,
        "$1$2acctstoptime    = NULL, \\\n$2acctterminatecause = '', \\\n$2$3",
        $content,
        1,
        $cnt
    );
    if ($cnt > 0 && $newContent !== null) {
        $content = $newContent;
        echo "Patched interim-update query (count={$cnt}).\n";
    } else {
        fwrite(STDERR, "ERROR: Could not locate interim-update query block.\n");
        exit(1);
    }
} else {
    echo "interim-update query already patched.\n";
}

if ($content !== $orig) {
    file_put_contents($path, $content);
    echo "Saved {$path} (backup at {$backup}).\n";
} else {
    echo "No changes needed.\n";
}
