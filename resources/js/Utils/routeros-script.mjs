/**
 * OpenVPN CLI compatibility: ROS 6 calls AES-CBC "aes256", ROS 7 uses
 * "aes256-cbc". ROS 6 is TCP-only and has no protocol selector.
 * Keep these settings aligned with the VIZBILL TCP/1195 server.
 * https://help.mikrotik.com/docs/spaces/ROS/pages/2031655/OpenVPN
 */
export const defaultRouterOsVersion = 'auto';

// Verified against MikroTik's release announcements, not a live update feed.
// https://mikrotik.com/download/changelogs?channelFilter=&versionFilter=
export const routerOsReleaseSnapshot = Object.freeze({
    checkedAt: '2026-12-10',
    latestStable: '7.25.3',
    latestStableMinor: 25,
    latestLongTerm: '7.24.8',
    latestTesting: '7.26rc2',
});

// Group by actual emitted commands, plus universal 'auto' runtime detection in RouterOS script.
export const routerOsProfiles = Object.freeze([
    Object.freeze({
        value: 'auto',
        label: 'Otomatis — Semua Versi RouterOS v6 & v7 (Cerdas Auto-Detect)',
        major: null,
        minorRange: null,
        autoDetect: true,
        messageAuth: null,
        experimental: false,
        note: `Cerdas mendeteksi versi RouterOS langsung di router (/system resource get version) saat script di-paste: cocok untuk SEMUA versi ROS v6.x maupun v7.0–${routerOsReleaseSnapshot.latestStable}+ (otomatis menyesuaikan OpenVPN cipher/protocol, Message-Authenticator RADIUS 7.15+, dan sintaks Web Proxy).`,
    }),
    Object.freeze({
        value: 'v7-modern',
        label: 'RouterOS v7.15 ke atas (termasuk 7.20 – 7.25+)',
        major: 7,
        autoDetect: false,
        messageAuth: true,
        experimental: false,
        note: `OpenVPN TCP/1195, AES-256-CBC + SHA1. Balasan RADIUS wajib menyertakan Message-Authenticator (ROS 7.15+). TLS-crypt/GCM tidak diaktifkan karena server VPS belum menggunakannya. Mencakup Stable ${routerOsReleaseSnapshot.latestStable} dan Long-term ${routerOsReleaseSnapshot.latestLongTerm}; Beta/RC hanya untuk pengujian/lab.`,
    }),
    Object.freeze({
        value: 'v7-legacy',
        label: 'RouterOS v7.0 – v7.14',
        major: 7,
        autoDetect: false,
        messageAuth: false,
        experimental: false,
        note: 'OpenVPN TCP/1195 (default TCP, kompatibel v7.0–v7.14), AES-256-CBC + SHA1. Web Proxy otomatis menyesuaikan sintaks v7.0–v7.9 maupun v7.10–v7.14. Tanpa parameter require-message-auth yang baru tersedia di ROS 7.15.',
    }),
    Object.freeze({
        value: 'v6',
        label: 'RouterOS v6.44 – v6.49+ (Long-Term / OpenVPN TLS 1.2)',
        major: 6,
        minorRange: 'modern',
        autoDetect: false,
        messageAuth: false,
        experimental: false,
        note: 'OpenVPN TCP dengan sintaks khusus ROS 6 (cipher=aes256, tanpa protocol/verify-server-certificate) dan dukungan TLS 1.2 (v6.44+). Web Proxy memakai action=deny redirect-to.',
    }),
    Object.freeze({
        value: 'v6-legacy',
        label: 'RouterOS v6.0 – v6.43 (Legacy / API MD5 / Tanpa TLS 1.2)',
        major: 6,
        minorRange: 'legacy',
        autoDetect: false,
        messageAuth: false,
        experimental: false,
        note: 'Sintaks ROS v6 lawas (cipher=aes256, API MD5 challenge otomatis didukung server). Catatan: OpenVPN server VPS mewajibkan TLS 1.2 (baru ada di ROS 6.44+); untuk v6.0–v6.43 disarankan pakai mode IP Publik langsung atau upgrade router ke v6.49.x/v7.',
    }),
]);

export function getRouterOsProfile(osVersion) {
    let value = osVersion === 'v7' ? 'v7-modern'
        : osVersion === 'universal' ? 'auto'
        : osVersion === 'v6-modern' ? 'v6'
        : osVersion;

    const legacyMinorV7 = /^v7-(0|[1-9]\d*)$/.exec(value);
    if (legacyMinorV7) {
        const minor = Number(legacyMinorV7[1]);
        if (minor <= routerOsReleaseSnapshot.latestStableMinor) {
            value = minor >= 15 ? 'v7-modern' : 'v7-legacy';
        }
    }

    const minorV6 = /^v6-(0|[1-9]\d*)$/.exec(value);
    if (minorV6) {
        const minor = Number(minorV6[1]);
        if (minor <= 49) {
            value = minor >= 44 ? 'v6' : 'v6-legacy';
        }
    }

    if (value === 'v7-26rc2') {
        const modern = routerOsProfiles.find(item => item.value === 'v7-modern');
        return Object.freeze({
            ...modern,
            label: `RouterOS ${routerOsReleaseSnapshot.latestTesting} (Testing / Lab)`,
            experimental: true,
            note: 'TESTING: belum stabil; hanya untuk pengujian/lab. ' + modern.note,
        });
    }

    const profile = routerOsProfiles.find(item => item.value === value);
    if (!profile) throw new Error('Pilih RouterOS v6, v7, atau mode Otomatis yang tersedia sebelum membuat script VPN.');
    return profile;
}

export function getVersionGuardPattern(osVersion) {
    const profile = getRouterOsProfile(osVersion);
    if (profile.autoDetect) {
        return '^([6789])[.]';
    }
    if (profile.major === 6) {
        return profile.minorRange === 'legacy'
            ? '^6[.]([0-9]|[1-3][0-9]|4[0-3])([.]|[a-z]| |$)'
            : '^6[.](4[4-9]|[5-9][0-9]|[1-9][0-9][0-9]+)([.]|[a-z]| |$)';
    }
    return profile.messageAuth
        ? '^7[.](1[5-9]|[2-9][0-9]|[1-9][0-9][0-9]+)([.]|[a-z]| |$)'
        : '^7[.]([0-9]|1[0-4])([.]|[a-z]| |$)';
}

export function rosEscape(value) {
    if (value === null || value === undefined) return '';
    return String(value)
        .replace(/\\/g, '\\\\')
        .replace(/"/g, '\\"')
        .replace(/\$/g, '\\$')
        .replace(/\r?\n/g, '\\r\\n');
}

function quote(value) {
    return '"' + rosEscape(value) + '"';
}

// Keep installer commands as quoted data until the whole program compiles.
// A terminal parse error must not leave subsequent pasted commands executable.
function compileSnmpInstaller(script) {
    const fragments = script.replace(/\r\n/g, '\n').split('\n').flatMap(line => {
        const chars = Array.from(line + '\n');
        const parts = [];
        // Bound individual quoted literals, including long scheduler payloads.
        for (let at = 0; at < chars.length; at += 256) parts.push(quote(chars.slice(at, at + 256).join('')));
        return parts;
    });
    return [
        '# VIZBILL SNMP INSTALLER - PASTE SELURUH BLOK; JANGAN POTONG ATAU EDIT ISINYA',
        '# Seluruh source dikompilasi sebelum dijalankan. Kredensial tetap rahasia.',
        '{',
        ':local vizbillInstaller [:parse (',
        ...fragments.map((part, index) => part + (index < fragments.length - 1 ? ' .' : '')),
        ')];',
        '$vizbillInstaller;',
        '}',
    ].join('\n');
}

// ONT preparation must also work on an empty NAT table and retain Hotspot rules.
function addOntNatFirst(menu, settings) {
    const existing = `[${menu} find where dynamic=no]`;
    return `:if ([:len ${existing}] > 0) do={ ${menu} add ${settings} place-before=[:pick ${existing} 0] } else={ ${menu} add ${settings} };`;
}

function ontRemoteNatPreflight() {
    return [
        ':local vizbillOntNatIds [/ip firewall nat find where comment="Vizbill ONT"];',
        ':if ([:len $vizbillOntNatIds] > 1) do={ :error "Script dibatalkan: rule Vizbill ONT duplikat. Belum ada perubahan." };',
        ':if ([:len $vizbillOntNatIds] = 1) do={ :if (([/ip firewall nat get $vizbillOntNatIds chain] != "dstnat") || ([/ip firewall nat get $vizbillOntNatIds action] != "dst-nat") || ([/ip firewall nat get $vizbillOntNatIds protocol] != "tcp") || ([/ip firewall nat get $vizbillOntNatIds dst-port] != "8088") || ([/ip firewall nat get $vizbillOntNatIds to-ports] != "80") || ([/ip firewall nat get $vizbillOntNatIds dst-address-type] != "local") || (([/ip firewall nat get $vizbillOntNatIds src-address-list] != "") && ([/ip firewall nat get $vizbillOntNatIds src-address-list] != "VIZBILL-ONT-ADMINS"))) do={ :error "Script dibatalkan: rule Vizbill ONT berbeda dari standar. Periksa manual; belum ada perubahan." } };',
    ];
}

function ontRemoteNatBody() {
    return [
        '# Remote ONT HTTP: TCP port masuk 8088 -> port ONT 80; tidak mengambil port WebFig.',
        '# Rule baru NONAKTIF. 192.0.2.1 hanya placeholder, bukan IP pelanggan.',
        '# Tanpa batasan IP sumber. Mode publik dapat diakses siapa saja selama remote dibuka.',
        '# Aksi remote mengikuti IP VPN/NAS, memverifikasi sesi, lalu mengisi dst-address dan to-addresses.',
        ':if ([:len $vizbillOntNatIds] = 0) do={',
        '  ' + addOntNatFirst('/ip firewall nat', 'chain=dstnat action=dst-nat protocol=tcp dst-port=8088 dst-address-type=local to-addresses=192.0.2.1 to-ports=80 disabled=yes comment="Vizbill ONT"'),
        '} else={ :put "Vizbill ONT sudah ada: tujuan dan status rule dipertahankan. Jalur dan ACL bawaan lama disesuaikan saat aksi remote aplikasi." };',
    ];
}

// Standalone preparation avoids reinstalling VPN/RADIUS on an existing router.
// No inbound management access is enabled before the app validates its target.
export function buildOntRemoteNatScript() {
    return ['# VIZBILL - PERSIAPAN DST-NAT REMOTE ONT', '{',
        ...ontRemoteNatPreflight(), ...ontRemoteNatBody(), '}'].join('\n');
}

export function isIpAddress(value) {
    const str = String(value ?? '').trim();
    if (!str || /[\s/]/.test(str)) return false;
    if (/^(25[0-5]|2[0-4]\d|1?\d?\d)(\.(25[0-5]|2[0-4]\d|1?\d?\d)){3}$/.test(str)) {
        return true;
    }
    return str.includes(':') && /^[0-9a-fA-F:]+$/.test(str);
}

function extractHostname(urlOrHost) {
    const raw = String(urlOrHost ?? '').trim();
    if (!raw) return '';
    try {
        if (/^https?:\/\//i.test(raw)) {
            return new URL(raw).hostname;
        }
        return raw.split('/')[0].split(':')[0].trim();
    } catch {
        return '';
    }
}

export function buildOpenVpnClientCommand({ osVersion, endpoint, index = 0, nas }) {
    const profile = getRouterOsProfile(osVersion);
    const base = `/interface ovpn-client add disabled=${index === 0 ? 'no' : 'yes'} connect-to=${quote(endpoint)} port=1195 name="VIZBILL-VPN-${index + 1}" profile=VIZBILLVPN user=${quote(nas.vpn_user)} password=${quote(nas.vpn_password)} mode=ip add-default-route=no`;
    const comment = `comment=${quote('OpenVPN NAS billing; IP tunnel: ' + nas.vpn_ip)};`;

    if (profile.autoDetect) {
        const cmdV6 = `${base} cipher=aes256 auth=sha1 certificate=none ${comment}`;
        const cmdV70 = `${base} cipher=aes256-cbc auth=sha1 certificate=none ${comment}`;
        const cmdV74 = `${base} protocol=tcp cipher=aes256-cbc auth=sha1 certificate=none ${comment}`;
        const cmdV714 = `${base} protocol=tcp cipher=aes256-cbc auth=sha1 certificate=none verify-server-certificate=no ${comment}`;
        return `{ :local vizbillRosVersion [/system resource get version]; :if ($vizbillRosVersion ~ "^6[.]") do={ :if ($vizbillRosVersion ~ "^6[.]([0-9]|[1-3][0-9]|4[0-3])([.]|[a-z]| |\\\$)") do={ :log warning "VIZBILL: RouterOS < 6.44 tidak mendukung OpenVPN TLS 1.2 (upgrade ke 6.44+ atau pakai IP Publik)" }; [[:parse ${quote(cmdV6)}]] } else={ :if ($vizbillRosVersion ~ "^(7[.](1[4-9]|[2-9][0-9]+)|[89][.])") do={ [[:parse ${quote(cmdV714)}]] } else={ :if ($vizbillRosVersion ~ "^7[.]([4-9]|1[0-3])([.]|[a-z]| |\\\$)") do={ [[:parse ${quote(cmdV74)}]] } else={ [[:parse ${quote(cmdV70)}]] } } } }`;
    }

    let tlsAndTransport;
    if (profile.major === 6) {
        tlsAndTransport = 'cipher=aes256 auth=sha1 certificate=none';
    } else if (profile.messageAuth) {
        tlsAndTransport = 'protocol=tcp cipher=aes256-cbc auth=sha1 certificate=none verify-server-certificate=no';
    } else {
        tlsAndTransport = 'cipher=aes256-cbc auth=sha1 certificate=none';
    }
    return `${base} ${tlsAndTransport} ${comment}`;
}

export function buildRadiusAddCommand({ osVersion = defaultRouterOsVersion, radiusIp, radiusIsIp, vpnOn, nasItem, secret }) {
    const profile = getRouterOsProfile(osVersion);
    const base = `/radius add address=${radiusIsIp ? radiusIp : quote(radiusIp)}${vpnOn ? ` src-address=${nasItem.vpn_ip}` : ''} comment="VIZBILLRADIUS" authentication-port=1812 accounting-port=1813 secret="${secret}" service=ppp,hotspot timeout=3s`;

    if (profile.autoDetect) {
        const modern = `${base} require-message-auth=yes-for-request-resp;`;
        const legacy = `${base};`;
        return `{ :local vizbillRosVersion [/system resource get version]; :if ($vizbillRosVersion ~ "^(7[.](1[5-9]|[2-9][0-9]+)|[89][.])") do={ [[:parse ${quote(modern)}]] } else={ [[:parse ${quote(legacy)}]] } }`;
    }

    return `${base}${profile.messageAuth ? ' require-message-auth=yes-for-request-resp' : ''};`;
}

// Active/standby only: both endpoints assign the same NAS IP and gateway.
// Never bring up both tunnels. Stick to a healthy backup rather than flap back.
export function buildVpnFailoverWatchdog({ gateway, sourceIp, interfaceNames }) {
    if (!isIpAddress(gateway) || !isIpAddress(sourceIp) || interfaceNames.length < 1
        || interfaceNames.some(name => !/^VIZBILL-VPN-(\d+|BACKUP-L2TP)$/.test(name))) {
        throw new Error('Konfigurasi watchdog VPN tidak valid.');
    }
    return [
        '{',
        ':global vizbillVpnCooldown',
        ':global vizbillVpnFailures',
        ':if ([:typeof $vizbillVpnCooldown] != "num") do={ :set vizbillVpnCooldown 3 }',
        ':if ([:typeof $vizbillVpnFailures] != "num") do={ :set vizbillVpnFailures 0 }',
        `:local vpnNames {${interfaceNames.map(quote).join(';')}}`,
        ':local activeIndex -1',
        ':local enabledCount 0',
        ':local ordinal 0',
        ':foreach vpnName in=$vpnNames do={',
        '  :local ids [/interface find where name=$vpnName]',
        '  :if ([:len $ids] != 1) do={ :error "VIZBILL failover: interface hilang/duplikat; periksa konfigurasi" }',
        '  :if ([/interface get $ids disabled] = false) do={',
        '    :if ($activeIndex = -1) do={ :set activeIndex $ordinal }',
        '    :set enabledCount ($enabledCount + 1)',
        '  }',
        '  :set ordinal ($ordinal + 1)',
        '}',
        `:local routeIds [/ip route find where comment="STATIC ROUTE BY VIZBILL" and dst-address=${gateway}/32]`,
        ':if ([:len $routeIds] != 1) do={ :error "VIZBILL failover: route RADIUS hilang/duplikat" }',
        ':if ([/ip route get $routeIds disabled] = true) do={ :error "VIZBILL failover: route dinonaktifkan admin; tidak diubah" }',
        ':if ($activeIndex = -1) do={ :set activeIndex 0 }',
        ':local activeName ($vpnNames->$activeIndex)',
        ':if ($enabledCount != 1) do={',
        '  :foreach vpnName in=$vpnNames do={ :if ($vpnName != $activeName) do={ /interface disable [find where name=$vpnName] } }',
        '  /interface enable [find where name=$activeName]',
        '  :set vizbillVpnCooldown 3',
        '  :set vizbillVpnFailures 0',
        '}',
        '/ip route set $routeIds gateway=$activeName',
        ':if ($vizbillVpnCooldown > 0) do={',
        '  :set vizbillVpnCooldown ($vizbillVpnCooldown - 1)',
        '} else={',
        '  :local pingResult 0',
        '  :if ([/interface get [find where name=$activeName] running] = true) do={',
        `    :do { :set pingResult [/ping address=${gateway} src-address=${sourceIp} interface=$activeName count=3 interval=500ms] } on-error={ :set pingResult 0 }`,
        '  }',
        '  :if ($pingResult > 0) do={ :set vizbillVpnFailures 0 } else={ :set vizbillVpnFailures ($vizbillVpnFailures + 1) }',
        '  :if (($vizbillVpnFailures >= 2) && ([:len $vpnNames] > 1)) do={',
        '    :local nextIndex (($activeIndex + 1) % [:len $vpnNames])',
        '    :local nextName ($vpnNames->$nextIndex)',
        '    /interface disable [find where name=$activeName]',
        '    /ip route set $routeIds gateway=$nextName',
        '    /interface enable [find where name=$nextName]',
        '    :set vizbillVpnCooldown 3',
        '    :set vizbillVpnFailures 0',
        '    :log warning ("VIZBILL VPN FAILOVER -> " . $nextName)',
        '  }',
        '}',
        '}',
    ].join('\n');
}

export function buildVpnFailoverOnlyScript({ nas, osVersion, gateway, endpoints, hostname }) {
    if (!nas?.vpn_user || !nas?.vpn_password || !isIpAddress(nas.vpn_ip)
        || !isIpAddress(gateway) || gateway.includes(':') || nas.vpn_ip.includes(':')
        || endpoints.length !== 2 || endpoints[0] === endpoints[1]) {
        throw new Error('Failover VPN memerlukan dua endpoint berbeda dan kredensial/IP NAS lengkap.');
    }
    const versionPattern = getVersionGuardPattern(osVersion);
    const watchdog = buildVpnFailoverWatchdog({ gateway, sourceIp: nas.vpn_ip, interfaceNames: ['VIZBILL-VPN-1', 'VIZBILL-VPN-2'] });
    const backupCommand = buildOpenVpnClientCommand({ osVersion, endpoint: endpoints[1], index: 1, nas });
    const source = `:global vizbillVpnCooldown; :set vizbillVpnCooldown 3; :global vizbillVpnFailures; :set vizbillVpnFailures 0;`;
    return [
        '# VIZBILL FAILOVER VPN SAJA - UTAMA AKTIF, BACKUP SIAGA',
        '# Simpan backup; jalankan melalui Winbox lokal/MAC. Bukan Force Script.',
        '# Tidak menghapus VPN utama, akun pelanggan, RADIUS, firewall, atau profil.',
        '# Pemeriksaan 20 detik, 2 kegagalan berurutan; jeda TLS 60 detik setelah pindah.',
        '# Tidak otomatis kembali ke utama selama backup sehat. Internet pengguna tidak dijamin tanpa jeda.',
        '{',
        ':local version [/system resource get version];',
        `:if (!($version ~ ${quote(versionPattern)})) do={ :error "Batal: kelompok RouterOS tidak sesuai; belum ada perubahan" };`,
        ':local primaryIds [/interface ovpn-client find where name="VIZBILL-VPN-1"];',
        ':if ([:len $primaryIds] != 1) do={ :error "Batal: VPN utama VIZBILL-VPN-1 tidak ditemukan; belum ada perubahan" };',
        `:if ([/interface ovpn-client get $primaryIds user] != ${quote(nas.vpn_user)}) do={ :error "Batal: akun NAS tidak sesuai router; belum ada perubahan" };`,
        ':local primaryHost [/interface ovpn-client get $primaryIds connect-to];',
        `:if (($primaryHost != ${quote(endpoints[0])}) && ($primaryHost != ${quote(hostname || endpoints[0])})) do={ :error "Batal: endpoint VPN utama berbeda; belum ada perubahan" };`,
        ':if ([:len [/ppp profile find where name="VIZBILLVPN"]] != 1) do={ :error "Batal: profil VIZBILLVPN tidak ditemukan; belum ada perubahan" };',
        `:local routeIds [/ip route find where comment="STATIC ROUTE BY VIZBILL" and dst-address=${gateway}/32];`,
        ':if ([:len $routeIds] != 1) do={ :error "Batal: route RADIUS VIZBILL tidak sesuai; belum ada perubahan" };',
        ':local backupIds [/interface ovpn-client find where name="VIZBILL-VPN-2"];',
        ':if ([:len $backupIds] > 1) do={ :error "Batal: VPN backup duplikat; belum ada perubahan" };',
        ':if ([:len $backupIds] = 1) do={',
        `  :if (([/interface ovpn-client get $backupIds connect-to] != ${quote(endpoints[1])}) || ([/interface ovpn-client get $backupIds user] != ${quote(nas.vpn_user)})) do={ :error "Batal: VIZBILL-VPN-2 bukan backup NAS ini; belum ada perubahan" };`,
        '};',
        ':local schedulerIds [/system scheduler find where name="vizbillfailovervpn"];',
        ':if ([:len $schedulerIds] > 1) do={ :error "Batal: scheduler failover duplikat; belum ada perubahan" };',
        // All validation precedes the first write. Preserve primary settings and current backup state.
        `:if ([:len $backupIds] = 0) do={ ${backupCommand} } else={ /interface ovpn-client set $backupIds password=${quote(nas.vpn_password)} };`,
        source,
        `:if ([:len $schedulerIds] = 0) do={ /system scheduler add name=vizbillfailovervpn interval=20s start-time=startup policy=read,write,test on-event=${quote(watchdog)} } else={ /system scheduler set $schedulerIds interval=20s policy=read,write,test on-event=${quote(watchdog)} };`,
        ':put "VIZBILL: backup VPN dan watchdog terpasang. Uji perpindahan dari Winbox lokal sebelum mengandalkannya.";',
        '}',
        '# Pemulihan manual (jalankan melalui Winbox lokal/MAC):',
        '# /system scheduler disable [find where name="vizbillfailovervpn"]',
        '# /interface ovpn-client disable [find where name="VIZBILL-VPN-2"]',
        '# /ip route set [find where comment="STATIC ROUTE BY VIZBILL"] gateway=VIZBILL-VPN-1',
        '# /interface ovpn-client enable [find where name="VIZBILL-VPN-1"]',
    ].join('\n');
}

// Web Proxy redirect syntax differs across RouterOS versions:
// - ROS 6: action=deny redirect-to="URL"
// - ROS 7.10+: action=redirect action-data="URL"
// - ROS 7.0-7.14 (v7-legacy): tries action=redirect action-data first, falls back to action=deny redirect-to.
// - auto: picks action=redirect on 7.10+, action=deny redirect-to on v6 / 7.0-7.9 cleanly at runtime.
export function buildProxyRedirectCommand({ isolirUrl, publicIp, osVersion = defaultRouterOsVersion }) {
    const profile = getRouterOsProfile(osVersion);
    const dstFilter = isIpAddress(publicIp) ? ` dst-address=!${publicIp}` : '';
    const v6Cmd = `/ip proxy access add action=deny redirect-to=${quote(isolirUrl)} comment="DENY OTHER THAN THE ISOLIR IP THAT GOES TO THE WEB PROXY BY VIZBILL"${dstFilter} local-port=8097;`;
    const v7Cmd = `/ip proxy access add action=redirect action-data=${quote(isolirUrl)} comment="DENY OTHER THAN THE ISOLIR IP THAT GOES TO THE WEB PROXY BY VIZBILL"${dstFilter} local-port=8097;`;

    if (profile.autoDetect) {
        return `{ :local vizbillRosVersion [/system resource get version]; :if ($vizbillRosVersion ~ "^(7[.](1[0-9]|[2-9][0-9]+)|[89][.])") do={ [[:parse ${quote(v7Cmd)}]] } else={ [[:parse ${quote(v6Cmd)}]] } }`;
    }
    if (profile.major === 6) {
        return v6Cmd;
    }
    if (profile.messageAuth) {
        return v7Cmd;
    }
    return `:do { [[:parse ${quote(v7Cmd)}]] } on-error={ [[:parse ${quote(v6Cmd)}]] };`;
}

export function buildSnmpSection({ snmp, osVersion = defaultRouterOsVersion }) {
    if (!snmp?.enabled) return { preflight: [], commands: [] };
    const fail = message => { throw new Error(message); };
    if (Number(snmp.port || 161) !== 161) fail('Agent SNMP RouterOS menggunakan UDP 161; port NAT khusus perlu pengaturan terpisah.');
    if (!/^[A-Za-z0-9_.@-]{1,64}$/.test(snmp.username || '')) fail('Username SNMPv3 belum valid. Simpan pengaturan router dahulu.');
    if (!['SHA', 'SHA256'].includes(snmp.auth_protocol)) fail('Pilih SHA/SHA1 atau SHA256 untuk SNMPv3.');
    for (const value of [snmp.auth_password, snmp.priv_password]) {
        if (typeof value !== 'string' || value.length < 8 || /[\x00-\x1f\x7f]/.test(value)) fail('Password SNMPv3 minimal 8 karakter dan tidak boleh mengandung karakter kontrol.');
    }
    if (!snmp.interface || /[\x00-\x1f\x7f]/.test(snmp.interface)) fail('Pilih nama interface monitoring SNMP yang valid.');
    const collectors = [...new Set(snmp.collectors || [])];
    if (!collectors.length || collectors.some(ip => !isIpAddress(ip) || ip.includes(':') || [0, 127].includes(Number(ip.split('.')[0])) || Number(ip.split('.')[0]) >= 224)) {
        fail('Script SNMP memerlukan alamat IPv4 VPS yang spesifik, bukan hostname atau jaringan terbuka.');
    }
    const profile = getRouterOsProfile(osVersion);
    if (profile.major === 6 && profile.minorRange === 'legacy') fail('Generator SNMP memerlukan RouterOS 6.46+ atau v7 agar community dapat ditandai tanpa menimpa konfigurasi lain. Upgrade atau konfigurasi SNMP manual.');
    if (snmp.auth_protocol === 'SHA256' && (profile.major === 6 || (profile.major === 7 && !profile.messageAuth))) fail('SNMP SHA256 memerlukan RouterOS 7.25+. Untuk ROS 6 / 7.0–7.24 pilih SHA/SHA1 di Edit Router, lalu buat ulang script.');
    const marker = 'VIZBILL SNMPv3';
    const list = 'VIZBILL-SNMP-COLLECTORS';
    const filter = (menu, comment, conditions) => `:if ([:len [${menu} find comment=${quote(comment)}]] = 0) do={ ${menu} add ${conditions} comment=${quote(comment)} } else={ ${menu} set [find comment=${quote(comment)}] ${conditions} disabled=no }; ${menu} move [find comment=${quote(comment)}] 0;`;
    const v6Drop = filter('/ipv6 firewall filter', 'VIZBILL SNMP BLOCK IPv6', 'chain=input action=drop protocol=udp dst-port=161');
    const supportedRos6Pattern = '^6[.](4[6-9]|[5-9][0-9]|[1-9][0-9][0-9]+)([.]|[a-z]| |$)';
    const sha256Ros7Pattern = '^7[.](2[5-9]|[3-9][0-9]|[1-9][0-9][0-9]+)([.]|[a-z]| |$)';
    const preflight = [
        '### PREFLIGHT SNMPv3 - SEBELUM PERUBAHAN KONFIGURASI ###',
        ':local vizbillSnmpRos [/system resource get version];',
        ':if (($vizbillSnmpRos ~ "^6[.]") && (!($vizbillSnmpRos ~ ' + quote(supportedRos6Pattern) + '))) do={ :error "Generator SNMP memerlukan ROS 6.46+ atau v7; upgrade atau konfigurasi SNMP manual." };',
        ':if ([:len [/interface find name=' + quote(snmp.interface) + ']] = 0) do={ :error "SNMP dibatalkan: interface uplink tidak ditemukan. Perbaiki nama interface di aplikasi." };',
        ...(snmp.auth_protocol === 'SHA256' ? [
            ':local vizbillSnmpVersion [/system resource get version];',
            ':if (!(($vizbillSnmpVersion ~ ' + quote(sha256Ros7Pattern) + ') || ($vizbillSnmpVersion ~ "^[89][.]"))) do={ :error "SNMP SHA256 memerlukan ROS 7.25+. Pilih SHA/SHA1 di Edit Router untuk versi lama." };',
        ] : []),
        ':local vizbillSnmpIds [/snmp community find name=' + quote(snmp.username) + '];',
        ':if ([:len $vizbillSnmpIds] > 1) do={ :error "SNMP dibatalkan: username community duplikat." };',
        ':if ([:len $vizbillSnmpIds] = 1) do={ :if ([/snmp community get $vizbillSnmpIds comment] != ' + quote(marker) + ') do={ :error "SNMP dibatalkan: nama community sudah dipakai konfigurasi lain. Gunakan username SNMP khusus VIZBILL." } };',
        ':foreach vizbillSnmpEntry in=[/ip firewall address-list find list=' + quote(list) + '] do={ :if ([/ip firewall address-list get $vizbillSnmpEntry comment] != ' + quote(marker) + ') do={ :error "SNMP dibatalkan: address-list VIZBILL-SNMP-COLLECTORS dipakai konfigurasi lain." } };',
        ':local vizbillSnmpV6 false;',
        ':do { [[:parse "/ipv6 firewall filter print count-only"]]; :set vizbillSnmpV6 true } on-error={ :set vizbillSnmpV6 false };',
        ':if (!$vizbillSnmpV6) do={ :if (!([/system resource get version] ~ "^6[.]")) do={ :error "SNMP dibatalkan: firewall IPv6 tidak dapat diperiksa." }; :foreach vizbillSnmpPackage in=[/system package find name="ipv6"] do={ :if (![/system package get $vizbillSnmpPackage disabled]) do={ :error "SNMP dibatalkan: paket IPv6 aktif tetapi firewall tidak dapat diperiksa." } } };',
    ];
    const addresses = collectors.map(ip => ip + '/32').join(',');
    const settings = `addresses=${quote(addresses)} security=private read-access=yes write-access=no authentication-protocol=${snmp.auth_protocol === 'SHA' ? 'SHA1' : 'SHA256'} authentication-password=${quote(snmp.auth_password)} encryption-protocol=AES encryption-password=${quote(snmp.priv_password)} comment=${quote(marker)} disabled=no`;
    // Parse community commands only after runtime guards (comment/disabled were
    // added in 6.46; SHA256 in 7.25), before touching an old agent's settings.
    const communityCommand = command => `[[:parse ${quote(command)}]]`;
    const commands = [
        '### SNMPv3 NOC - READ ONLY; UDP 161 HANYA DARI KOLEKTOR VPS ###',
        '# IP kolektor: ' + collectors.join(', ') + '. Tambahkan kolektor lain di NOC_SNMP_COLLECTOR_IPS bila diperlukan.',
        '# Firewall SNMP dibatasi untuk daftar ini; community lain dan port layanan lain tidak dihapus.',
        ':foreach vizbillSnmpEntry in=[/ip firewall address-list find list=' + quote(list) + ' comment=' + quote(marker) + '] do={ /ip firewall address-list remove $vizbillSnmpEntry };',
        ...collectors.map(ip => '/ip firewall address-list add list=' + quote(list) + ' address=' + ip + '/32 comment=' + quote(marker) + ';'),
        filter('/ip firewall filter', 'VIZBILL SNMP BLOCK', `chain=input action=drop protocol=udp dst-port=161 src-address-list=${quote('!' + list)}`),
        filter('/ip firewall filter', 'VIZBILL SNMP ALLOW', `chain=input action=accept protocol=udp dst-port=161 src-address-list=${quote(list)}`),
        ':if ($vizbillSnmpV6) do={ [[:parse ' + quote(v6Drop) + ']] };',
        ':if ([:len $vizbillSnmpIds] = 0) do={ ' + communityCommand('/snmp community add name=' + quote(snmp.username) + ' ' + settings) + ' } else={ ' + communityCommand('/snmp community set [find name=' + quote(snmp.username) + '] ' + settings) + ' };',
        '/snmp set enabled=yes;',
        ':put "VIZBILL SNMPv3 siap. Tunggu dua sampel collector NOC; jangan bagikan script berisi password ini.";',
    ];
    return { preflight, commands };
}

export function buildRouterOsScript({
    routerName,
    nasItem,
    osVersion = defaultRouterOsVersion,
    serverIp,
    hostname,
    vpn,
    clientPool,
    isolirUrl,
    apiPort,
    footerTitle = 'KREDENSI AKSES API VIZBILL:',
    force = false,
    failoverOnly = false,
    snmp = null,
}) {
    if (!nasItem) return '';

    const osProfile = getRouterOsProfile(osVersion);
    const publicHost = String(serverIp || hostname || '').trim() || '157.66.140.17';
    const publicIsIp = isIpAddress(publicHost);
    const vpnOn = Boolean(vpn?.enabled && nasItem.vpn_user && nasItem.vpn_ip);
    const radiusIp = vpnOn ? (vpn?.gateway || '10.9.0.1') : publicHost;
    const radiusIsIp = isIpAddress(radiusIp);
    const radiusHostMask = radiusIp.includes(':') ? 128 : 32;
    const endpoints = vpn?.endpoints?.length ? vpn.endpoints : [publicHost];
    const backup = vpn?.backup || null;
    const backupOn = Boolean(vpnOn && backup?.enabled && backup?.l2tp_enabled && backup?.endpoint && backup?.ipsec_secret);
    if (failoverOnly) {
        if (!vpnOn || force) throw new Error('Pilih mode VPN dan nonaktifkan Force untuk membuat script failover saja.');
        return buildVpnFailoverOnlyScript({ nas: nasItem, osVersion, gateway: radiusIp, endpoints, hostname });
    }
    const snmpSection = buildSnmpSection({ snmp, osVersion });
    const pool = clientPool || {
        name: 'VIZBILLPOOL',
        network: '10.200.192.0/20',
        local_address: '10.200.192.1',
        ranges: '10.200.192.2-10.200.207.254',
    };
    const safeIsolirUrl = isolirUrl || 'isolir.apm2.com';
    const isolirHost = extractHostname(safeIsolirUrl);
    const secret = rosEscape(nasItem.secret || '');
    const name = String(routerName || nasItem.shortname || 'VIZBILL-ROUTER').replace(/[\r\n]+/g, ' ');
    const apiUser = nasItem.api_user || 'VIZBILLAPI';
    const apiPass = nasItem.api_password || '';
    const resolvedApiPort = apiPort || nasItem.api_port || 8728;
    const coaPort = nasItem.coa_port || 3799;

    const profiles = [
        { name: 'VIZBILLRADIUS', cookie: '1w', refresh: '1m', keepalive: '2m' },
        { name: 'VIZBILLRADIUS-Short', cookie: '1w', refresh: '1m', keepalive: '2m' },
        { name: 'VIZBILLRADIUS-Long', cookie: '4w2d', refresh: '6d10m', keepalive: '6d' },
    ];

    const L = [];
    L.push(`# COPY PASTE ALL SCRIPTS TO THE NEW MIKROTIK TERMINAL`);
    L.push(`# VIZBILL RADIUS - ${osProfile.label} - Router: ${name}`);
    L.push(`# ${osProfile.note}`);
    L.push(`# Periksa versi router dengan /system resource print; pilih Otomatis untuk deteksi cerdas v6 & v7.`);
    L.push(`#############################################################`);
    L.push('{');
    L.push(...snmpSection.preflight);
    L.push(...ontRemoteNatPreflight());
    L.push(`/system identity set name=${quote(name)};`);
    L.push(`/ip dns set allow-remote-requests=yes;`);
    L.push(``);

    L.push(`### 1. USER API (MONITORING, MIGRASI & DISABLE/ENABLE KONEKSI PELANGGAN) ###`);
    L.push(`:if ([:len [/user group find name="VIZBILL-API"]] = 0) do={ /user group add name="VIZBILL-API" policy=read,write,api,test,sensitive } else={ /user group set [find name="VIZBILL-API"] policy=read,write,api,test,sensitive };`);
    L.push(`/user rem [find comment~"APM2"];`);
    L.push(`/user rem [find comment~"VIZBILL"];`);
    L.push(`/user add name=${quote(apiUser)} password=${quote(apiPass)} group="VIZBILL-API"${radiusIsIp ? ` address=${radiusIp}/${radiusHostMask}` : ''} comment="USER FOR VIZBILL BILLING API (DON'T CHANGE IT)";`);
    L.push(`/ip service set api disabled=no port=${resolvedApiPort};`);
    L.push(``);

    L.push(`### 2. RADIUS ###`);
    L.push(`/ppp aaa set use-radius=yes accounting=yes interim-update=1m;`);
    L.push(`/radius incoming set accept=yes port=${coaPort};`);
    L.push(`/radius rem [find comment~"APM2RADIUS"];`);
    L.push(`/radius rem [find comment~"VIZBILLRADIUS"];`);
    L.push(buildRadiusAddCommand({ osVersion, radiusIp, radiusIsIp, vpnOn, nasItem, secret }));
    L.push(``);

    L.push(`### 3. IP POOL PELANGGAN ###`);
    L.push(`:if ([:len [/ip pool find name=${quote(pool.name)}]] = 0) do={ /ip pool add name=${quote(pool.name)} ranges=${pool.ranges} comment=${quote('Network : ' + pool.network)} } else={ /ip pool set [find name=${quote(pool.name)}] ranges=${pool.ranges} comment=${quote('Network : ' + pool.network)} };`);
    L.push(``);

    L.push(`### 4. HOTSPOT PROFILE & USER PROFILE ###`);
    const hotspotCommands = [
        `/ip hotspot profile set login-by=http-chap,http-pap,cookie,mac-cookie http-cookie-lifetime=4w2d use-radius=yes radius-accounting=yes [find];`,
        ...['APM2RADIUS', 'APM2RADIUS-Short', 'APM2RADIUS-Long'].map(p => `/ip hotspot user profile remove [find name="${p}"];`),
        ...profiles.map(p => `/ip hotspot user profile remove [find name="${p.name}"];`),
        ...profiles.map(p => `/ip hotspot user profile add name=${p.name} mac-cookie-timeout=${p.cookie} status-autorefresh=${p.refresh} keepalive-timeout=${p.keepalive} shared-users=1;`),
        `/ip hotspot user profile set [find default=yes] keepalive-timeout=2m mac-cookie-timeout=1w shared-users=1 status-autorefresh=1m;`,
    ];
    L.push(`:do {`);
    hotspotCommands.forEach(cmd => {
        L.push(osProfile.major === 6 || osProfile.autoDetect ? `  [[:parse ${quote(cmd)}]]` : `  ${cmd}`);
    });
    L.push(`} on-error={ :log warning "VIZBILL: Konfigurasi Hotspot dilewati (paket/profile tidak aktif)" }`);
    L.push(``);

    L.push(`### 5. PPP PROFILE ###`);
    ['APM2RADIUS', 'APM2RADIUS-Short', 'APM2RADIUS-Long'].forEach(p => L.push(`:do { /ppp profile remove [find name="${p}"]; } on-error={};`));
    profiles.forEach(p => L.push(`:if ([:len [/ppp profile find name=${quote(p.name)}]] = 0) do={ /ppp profile add name=${p.name} insert-queue-before=first local-address=${pool.local_address} remote-address=${quote(pool.name)} only-one=default } else={ /ppp profile set [/ppp profile find name=${quote(p.name)}] insert-queue-before=first local-address=${pool.local_address} remote-address=${quote(pool.name)} only-one=default };`));
    L.push(``);

    L.push(`### 6. SISTEM ISOLIR (WEB PROXY REDIRECT) ###`);
    L.push(`/ip firewall address-list rem [find list=APM2BYPASS];`);
    L.push(`/ip firewall address-list rem [find list=VIZBILLBYPASS];`);
    L.push(`/ip firewall address-list add address=${quote(publicHost)} comment="DEFAULT BY VIZBILL (DONT CHANGE IT)" list=VIZBILLBYPASS;`);
    if (isolirHost && isolirHost !== publicHost) {
        L.push(`/ip firewall address-list add address=${quote(isolirHost)} comment="DEFAULT BY VIZBILL (DONT CHANGE IT)" list=VIZBILLBYPASS;`);
    }
    L.push(`:do {`);
    L.push(`  /ip proxy set enabled=yes port=8097;`);
    L.push(`  /ip proxy access rem [find comment~"APM2"];`);
    L.push(`  /ip proxy access rem [find comment~"VIZBILL"];`);
    L.push(`  ${buildProxyRedirectCommand({ isolirUrl: safeIsolirUrl, publicIp: publicIsIp ? publicHost : null, osVersion })}`);
    L.push(`} on-error={ :log warning "VIZBILL: Konfigurasi Web Proxy dilewati" }`);
    L.push(`/ip firewall nat remove [find comment="APM2ISOLIR"];`);
    L.push(`/ip firewall nat remove [find comment="VIZBILLISOLIR"];`);
    L.push(`/ip firewall nat add action=redirect chain=dstnat comment=VIZBILLISOLIR dst-address-list=!VIZBILLBYPASS dst-port=80 protocol=tcp src-address-list=VIZBILLISOLIR to-ports=8097;`);
    L.push(`/ip firewall filter remove [find comment="APM2ISOLIR"];`);
    L.push(`/ip firewall filter remove [find comment="VIZBILLISOLIR"];`);
    L.push(`/ip firewall filter add action=drop chain=forward comment=VIZBILLISOLIR dst-address-list=!VIZBILLBYPASS dst-port=!53,5353 protocol=udp src-address-list=VIZBILLISOLIR;`);
    L.push(`/ip firewall filter add action=drop chain=forward comment=VIZBILLISOLIR dst-address-list=!VIZBILLBYPASS protocol=tcp src-address-list=VIZBILLISOLIR;`);
    L.push(``);

    L.push(`### REMOTE ONT - TCP 8088 KE 80 (NONAKTIF SAMPAI AKSI REMOTE) ###`);
    L.push(...ontRemoteNatBody());
    L.push('');

    if (vpnOn) {
        L.push(`### 7. VPN OPENVPN UTAMA${backupOn ? ' + L2TP/IPSEC CADANGAN' : ''} KE SERVER VIZBILL ###`);
        if (osProfile.major === 6 && osProfile.minorRange === 'legacy') {
            L.push(`# PERHATIAN ROS v6.0-v6.43: OpenVPN server mewajibkan TLS 1.2 (baru tersedia di ROS 6.44+). Jika gagal konek, upgrade ke 6.49.x atau pakai mode IP Publik.`);
        }
        L.push(`/system scheduler rem [find name~"apm2failovervpn"];`);
        L.push(`/system scheduler rem [find name~"vizbillfailovervpn"];`);
        L.push(`/interface l2tp-client remove [find name~"APM2-VPN"];`);
        L.push(`/interface sstp-client remove [find name~"APM2-VPN"];`);
        L.push(`/interface ovpn-client remove [find name~"APM2-VPN"];`);
        L.push(`/interface l2tp-client remove [find name~"VIZBILL-VPN"];`);
        L.push(`/interface sstp-client remove [find name~"VIZBILL-VPN"];`);
        L.push(`/interface ovpn-client remove [find name~"VIZBILL-VPN"];`);
        L.push(`/ppp profile remove [find name="APM2VPN"];`);
        L.push(`/ppp profile remove [find name="VIZBILLVPN"];`);
        L.push(`/ppp profile add name=VIZBILLVPN change-tcp-mss=yes only-one=default use-encryption=no comment="DEFAULT BY VIZBILL (DON'T CHANGE IT)";`);
        L.push(`# PERINGATAN: identitas server VPN tidak diverifikasi; gunakan jaringan tepercaya.`);
        endpoints.forEach((ep, i) => {
            L.push(buildOpenVpnClientCommand({ osVersion, endpoint: ep, index: i, nas: nasItem }));
        });
        if (backupOn) {
            L.push(`/interface l2tp-client add disabled=yes connect-to=${quote(backup.endpoint)} name="VIZBILL-VPN-BACKUP-L2TP" profile=VIZBILLVPN user=${quote(nasItem.vpn_user)} password=${quote(nasItem.vpn_password)} use-ipsec=yes ipsec-secret=${quote(backup.ipsec_secret)} add-default-route=no comment=${quote('L2TP/IPsec backup NAS billing; IP tunnel: ' + nasItem.vpn_ip)};`);
        }
        L.push(``);

        L.push(`### 8. STATIC ROUTE RADIUS LEWAT VPN ###`);
        L.push(`/ip route remove [find comment="STATIC ROUTE BY APM2"];`);
        L.push(`/ip route remove [find comment="STATIC ROUTE BY VIZBILL"];`);
        L.push(`/ip route add dst-address=${radiusIp}/${radiusHostMask} gateway=VIZBILL-VPN-1 comment="STATIC ROUTE BY VIZBILL";`);
        L.push(``);

        const failover = buildVpnFailoverWatchdog({ gateway: radiusIp, sourceIp: nasItem.vpn_ip,
            interfaceNames: [...endpoints.map((_, i) => `VIZBILL-VPN-${i + 1}`), ...(backupOn ? ['VIZBILL-VPN-BACKUP-L2TP'] : [])] });
        L.push(`### 9. SCHEDULER FAILOVER VPN (20 DETIK, 2 KEGAGALAN; JEDA TLS 60 DETIK) ###`);
        L.push(`:global vizbillVpnCooldown; :set vizbillVpnCooldown 3; :global vizbillVpnFailures; :set vizbillVpnFailures 0;`);
        L.push(`/system scheduler add interval=20s name=vizbillfailovervpn start-time=startup policy=read,write,test on-event=${quote(failover)};`);
        L.push(``);
    }

    L.push(...snmpSection.commands);
    L.push(`#############################################################`);
    L.push(`# ${footerTitle}`);
    L.push(`#   Host API      : ${vpnOn ? nasItem.vpn_ip + ' (IP OpenVPN)' : (nasItem.nasname || '(IP router)')}`);
    L.push(`#   Port API      : ${resolvedApiPort}`);
    L.push(`#   Username API  : ${rosEscape(apiUser)}`);
    L.push(`#   Password API  : ${rosEscape(apiPass)}`);

    L.push(':put "VIZBILL: konfigurasi selesai. Jalankan Cek Koneksi di aplikasi.";');
    L.push('}');
    const script = L.join('\n');
    if (force) return buildForceRouterScript({ script, nas: nasItem, osVersion, snmp });
    return snmp?.enabled ? compileSnmpInstaller(script) : script;
}

// Force rebuild reserved integration entries only. Subscriber accounts and
// profile/pool bindings are preserved; preflight errors stop the outer block.
export function buildForceRouterScript({ script, nas, osVersion, snmp = null }) {
    const profile = getRouterOsProfile(osVersion);
    const apiUser = String(nas.api_user || 'VIZBILLAPI');
    if (!script?.trim() || !nas.api_password || !nas.secret) {
        throw new Error('Kredensial API dan secret RADIUS harus lengkap sebelum membuat Force Script.');
    }
    if (apiUser.trim().toLowerCase() === 'admin' || /[\x00-\x1f\x7f]/.test(apiUser)) {
        throw new Error('Force Script memerlukan akun API khusus VIZBILL, bukan akun admin.');
    }
    if (script.includes('/interface ovpn-client add ') && (!nas.vpn_user || !nas.vpn_password)) {
        throw new Error('Username dan password VPN harus lengkap sebelum membuat Force Script.');
    }
    const menus = [
        '/user', '/radius', '/ip hotspot user profile', '/ppp profile',
        '/ip firewall address-list', '/ip proxy access', '/ip firewall nat',
        '/ip firewall filter', '/system scheduler', '/interface l2tp-client',
        '/interface sstp-client', '/interface ovpn-client', '/ip route',
    ];
    const unescapeRos = (str) => str
        .replace(/\\r\\n/g, '\n')
        .replace(/\\\$/g, '$')
        .replace(/\\"/g, '"')
        .replace(/\\\\/g, '\\');

    const body = script.replace(/\r\n/g, '\n').split('\n')
        .filter(line => {
            const trimmed = line.trim();
            const parseWrap = /^\[\[:parse "(.+)"\]\]$/.exec(trimmed);
            const inner = parseWrap ? unescapeRos(parseWrap[1]) : trimmed;
            if (inner.startsWith(':do { /ppp profile remove ')) return false;
            return !menus.some(menu => inner.startsWith(menu + ' remove ') || inner.startsWith(menu + ' rem '));
        })
        .map(line => {
            const indent = /^(\s*)/.exec(line)?.[1] || '';
            const trimmed = line.trim();
            const parseWrap = /^\[\[:parse "(.+)"\]\]$/.exec(trimmed);
            const inner = parseWrap ? unescapeRos(parseWrap[1]) : trimmed;
            const match = /^(\/ip hotspot user profile|\/ppp profile) add name=(VIZBILLRADIUS(?:-Short|-Long)?|VIZBILLVPN) (.+);$/.exec(inner);
            if (!match) return line;
            const [, menu, name, settings] = match;
            const selector = '[' + menu + ' find name=' + quote(name) + ']';
            const upsert = ':if ([:len ' + selector + '] = 0) do={ ' + menu + ' add name=' + quote(name) + ' ' + settings + ' } else={ ' + menu + ' set ' + selector + ' ' + settings + ' };';
            return indent + (parseWrap ? `[[:parse ${quote(upsert)}]]` : upsert);
        });
    const versionPattern = getVersionGuardPattern(osVersion);
    const vpnNames = quote('^VIZBILL-VPN-([0-9]+|BACKUP-L2TP)$');
    const forceScript = [
        '# FORCE SCRIPT VIZBILL - HAPUS ENTRI INTEGRASI LAMA DAN PASANG KONFIGURASI BARU',
        '# Simpan backup dahulu. Jalankan via Winbox lokal/MAC, bukan melalui VPN yang akan diganti.',
        '# VPN/RADIUS dapat terputus sementara. Akun pelanggan tidak dihapus; profil/pool diperbarui di tempat.',
        '{',
        ':local vizbillRosVersion [/system resource get version];',
        ':if (!($vizbillRosVersion ~ ' + quote(versionPattern) + ')) do={ :error "FORCE dibatalkan: kelompok RouterOS tidak sesuai. Belum ada konfigurasi yang dihapus." };',
        ':local vizbillApiIds [/user find name=' + quote(apiUser) + '];',
        ':if ([:len $vizbillApiIds] > 0) do={ :if ([/user get $vizbillApiIds group] != "VIZBILL-API") do={ :error "FORCE dibatalkan: akun API yang sama bukan milik grup VIZBILL-API. Belum ada konfigurasi yang dihapus." } };',
        ...buildSnmpSection({ snmp, osVersion }).preflight,
        ...ontRemoteNatPreflight(),
        '### HAPUS HANYA ENTRI INTEGRASI DENGAN NAMA/KOMENTAR KHUSUS VIZBILL ###',
        '/system scheduler remove [find name="vizbillfailovervpn"];',
        '/ip route remove [find comment="STATIC ROUTE BY VIZBILL"];',
        ...['ovpn-client', 'sstp-client', 'l2tp-client'].map(menu => '/interface ' + menu + ' remove [find name~' + vpnNames + '];'),
        ':if ([:len $vizbillApiIds] > 0) do={ /user remove $vizbillApiIds };',
        '/radius remove [find comment="VIZBILLRADIUS"];',
        '/ip proxy access remove [find comment="DENY OTHER THAN THE ISOLIR IP THAT GOES TO THE WEB PROXY BY VIZBILL"];',
        '/ip firewall nat remove [find comment="VIZBILLISOLIR"];',
        '/ip firewall filter remove [find comment="VIZBILLISOLIR"];',
        '/ip firewall address-list remove [find list="VIZBILLBYPASS"];',
        '### PASANG KONFIGURASI TERBARU; PERTAHANKAN RELASI PROFIL PELANGGAN ###',
        ...body,
        ':put "VIZBILL Force Script selesai. Periksa status VPN dan RADIUS.";',
        '}',
    ].join('\n');
    return snmp?.enabled ? compileSnmpInstaller(forceScript) : forceScript;
}

/**
 * Script Watchdog Auto-Failover RADIUS -> Backup PPPoE Secret & Hotspot User Lokal.
 * Akun aktif ditandai VIZBILL-BACKUP:AKTIF (enable saat RADIUS down);
 * akun terisolir ditandai VIZBILL-BACKUP:ISOLIR (selalu tetap disabled=yes).
 */
export function buildRadiusBackupWatchdogScript({ nasItem, serverIp, hostname }) {
    const vpnOn = Boolean(nasItem?.vpn_ip);
    const radiusIp = isIpAddress(serverIp) ? serverIp : (extractHostname(hostname) || '127.0.0.1');
    const vpnSrcIp = vpnOn && isIpAddress(nasItem?.vpn_ip) ? nasItem.vpn_ip : null;
    const pingCmd = vpnSrcIp
        ? `:set pingOk [/ping address=${radiusIp} src-address=${vpnSrcIp} count=2 interval=500ms]`
        : `:set pingOk [/ping address=${radiusIp} count=2 interval=500ms]`;

    const watchdogEvent = [
        '{',
        ':global vizbillRadFailCount;',
        ':global vizbillRadRecoverCount;',
        ':global vizbillRadBackupActive;',
        ':if ([:typeof $vizbillRadFailCount] != "num") do={ :set vizbillRadFailCount 0; }',
        ':if ([:typeof $vizbillRadRecoverCount] != "num") do={ :set vizbillRadRecoverCount 0; }',
        ':if ([:typeof $vizbillRadBackupActive] != "bool") do={ :set vizbillRadBackupActive false; }',
        ':local pingOk 0;',
        `:do { ${pingCmd}; } on-error={ :set pingOk 0; }`,
        ':if ($pingOk > 0) do={',
        '  :set vizbillRadFailCount 0;',
        '  :if ($vizbillRadBackupActive = true) do={',
        '    :set vizbillRadRecoverCount ($vizbillRadRecoverCount + 1);',
        '    :if ($vizbillRadRecoverCount >= 3) do={',
        '      :do {',
        '        /ppp secret disable [find where comment~"VIZBILL-BACKUP:"];',
        '        :foreach actId in=[/ppp active find] do={',
        '          :if ([/ppp active get $actId radius] != true) do={',
        '            :local actName [/ppp active get $actId name];',
        '            :if ([:len [/ppp secret find where name=$actName and comment~"VIZBILL-BACKUP:"]] > 0) do={',
        '              /ppp active remove $actId;',
        '            }',
        '          }',
        '        }',
        '      } on-error={};',
        '      :do {',
        '        /ip hotspot user disable [find where comment~"VIZBILL-BACKUP:"];',
        '        :foreach hsActId in=[/ip hotspot active find] do={',
        '          :if ([/ip hotspot active get $hsActId radius] != true) do={',
        '            :local hsUser [/ip hotspot active get $hsActId user];',
        '            :if ([:len [/ip hotspot user find where name=$hsUser and comment~"VIZBILL-BACKUP:"]] > 0) do={',
        '              /ip hotspot active remove $hsActId;',
        '            }',
        '          }',
        '        }',
        '      } on-error={};',
        '      :set vizbillRadBackupActive false;',
        '      :set vizbillRadRecoverCount 0;',
        '      :log warning "VIZBILL: RADIUS pulih -> Backup PPPoE & Hotspot Lokal dinonaktifkan, kembali ke RADIUS.";',
        '    }',
        '  }',
        '} else={',
        '  :set vizbillRadRecoverCount 0;',
        '  :set vizbillRadFailCount ($vizbillRadFailCount + 1);',
        '  :if (($vizbillRadBackupActive = false) && ($vizbillRadFailCount >= 3)) do={',
        '    :do {',
        '      /ppp secret enable [find where comment~"VIZBILL-BACKUP:AKTIF"];',
        '      /ppp secret disable [find where comment~"VIZBILL-BACKUP:ISOLIR"];',
        '    } on-error={};',
        '    :do {',
        '      /ip hotspot user enable [find where comment~"VIZBILL-BACKUP:AKTIF"];',
        '      /ip hotspot user disable [find where comment~"VIZBILL-BACKUP:ISOLIR"];',
        '    } on-error={};',
        '    :set vizbillRadBackupActive true;',
        '    :log warning "VIZBILL: RADIUS gangguan (3x cek gagal) -> Backup PPPoE & Hotspot Lokal DIAKTIFKAN.";',
        '  }',
        '}',
        '}',
    ].join('\n');

    return [
        '# VIZBILL AUTO-FAILOVER WATCHDOG: RADIUS -> BACKUP PPPoE SECRET & HOTSPOT USER LOKAL',
        '# Interval cek: 30 detik (3x gagal -> aktifkan backup lokal; 3x pulih -> kembali ke RADIUS).',
        '# Aman: akun terisolir (VIZBILL-BACKUP:ISOLIR) tetap terkunci disabled=yes.',
        ':do {',
        '  /system scheduler remove [find where name="vizbillradiusbackup"];',
        '} on-error={};',
        `/system scheduler add name="vizbillradiusbackup" interval=30s start-time=startup policy=read,write,test comment="Auto Failover RADIUS ke PPPoE & Hotspot Lokal [VIZBILL]" on-event=${quote(watchdogEvent)};`,
        ':put "VIZBILL: Watchdog Auto-Failover RADIUS -> Backup PPPoE & Hotspot Lokal berhasil dipasang.";',
    ].join('\n');
}
