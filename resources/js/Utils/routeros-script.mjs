/**
 * OpenVPN CLI compatibility: ROS 6 calls AES-CBC "aes256", ROS 7 uses
 * "aes256-cbc". ROS 6 is TCP-only and has no protocol selector.
 * Keep these settings aligned with the VIZBILL TCP/1195 server.
 * https://help.mikrotik.com/docs/spaces/ROS/pages/2031655/OpenVPN
 */
export const defaultRouterOsVersion = 'v7-modern';

// Verified against MikroTik's release announcements, not a live update feed.
// https://mikrotik.com/download/changelogs?channelFilter=&versionFilter=
export const routerOsReleaseSnapshot = Object.freeze({
    checkedAt: '2026-12-10',
    latestStable: '7.25.3',
    latestStableMinor: 25,
    latestLongTerm: '7.24.8',
    latestTesting: '7.26rc2',
});

// Group by actual emitted commands, not by every RouterOS release.
// 7.15 introduced the RADIUS parameter; newer OpenVPN features are not used
// by this server, so 7.17/7.20/etc. do not require separate script options.
export const routerOsProfiles = Object.freeze([
    Object.freeze({
        value: 'v7-modern', label: 'RouterOS v7.15 ke atas (termasuk 7.20)',
        major: 7, messageAuth: true, experimental: false,
        note: `OpenVPN TCP/1195, AES-256-CBC + SHA1. Balasan RADIUS wajib menyertakan Message-Authenticator (ROS 7.15+). TLS-crypt/GCM tidak diaktifkan karena server VPS belum menggunakannya. Mencakup Stable ${routerOsReleaseSnapshot.latestStable} dan Long-term ${routerOsReleaseSnapshot.latestLongTerm}; Beta/RC hanya untuk pengujian/lab.`,
    }),
    Object.freeze({
        value: 'v7-legacy', label: 'RouterOS v7.0 – v7.14',
        major: 7, messageAuth: false, experimental: false,
        note: 'OpenVPN TCP/1195 (default TCP, kompatibel v7.0–v7.14), AES-256-CBC + SHA1. Web Proxy otomatis menyesuaikan sintaks v7.0–v7.9 maupun v7.10–v7.14. Tanpa parameter require-message-auth yang baru tersedia di ROS 7.15.',
    }),
    Object.freeze({
        value: 'v6', label: 'RouterOS v6 (Legacy)', major: 6, minor: null,
        messageAuth: false, experimental: false,
        note: 'OpenVPN TCP dengan sintaks khusus ROS 6 (cipher=aes256, tanpa protocol/verify-server-certificate). Catatan: jika server OpenVPN VPS mewajibkan TLS 1.2, gunakan IP Publik langsung atau upgrade router ke ROS v7.',
    }),
]);

export function getRouterOsProfile(osVersion) {
    // Preserve the old generic selection when an existing page retains state.
    let value = osVersion === 'v7' ? defaultRouterOsVersion : osVersion;
    // Accept prior per-minor IDs without expanding the visible dropdown.
    const legacyMinor = /^v7-(0|[1-9]\d*)$/.exec(value);
    if (legacyMinor) {
        const minor = Number(legacyMinor[1]);
        if (minor <= routerOsReleaseSnapshot.latestStableMinor) {
            value = minor >= 15 ? 'v7-modern' : 'v7-legacy';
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
    if (!profile) throw new Error('Pilih RouterOS v6 atau kelompok v7 yang tersedia sebelum membuat script VPN.');
    return profile;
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
    let tlsAndTransport;
    if (profile.major === 6) {
        // ROS 6 has no protocol or verify-server-certificate parameter on ovpn-client.
        tlsAndTransport = 'cipher=aes256 auth=sha1 certificate=none';
    } else if (profile.messageAuth) {
        // ROS 7.15+ supports protocol=tcp, aes256-cbc, and verify-server-certificate=no.
        tlsAndTransport = 'protocol=tcp cipher=aes256-cbc auth=sha1 certificate=none verify-server-certificate=no';
    } else {
        // ROS 7.0-7.14: protocol was added in 7.4 (default TCP) and verify-server-certificate defaults to no.
        tlsAndTransport = 'cipher=aes256-cbc auth=sha1 certificate=none';
    }
    return `/interface ovpn-client add disabled=${index === 0 ? 'no' : 'yes'} connect-to=${quote(endpoint)} port=1195 name="VIZBILL-VPN-${index + 1}" profile=VIZBILLVPN user=${quote(nas.vpn_user)} password=${quote(nas.vpn_password)} mode=ip add-default-route=no ${tlsAndTransport} comment=${quote('OpenVPN NAS billing; IP tunnel: ' + nas.vpn_ip)};`;
}

// Web Proxy redirect syntax differs across RouterOS versions:
// - ROS 6: action=deny redirect-to="URL"
// - ROS 7.10+: action=redirect action-data="URL"
// - ROS 7.0-7.14 (v7-legacy): tries action=redirect action-data first, falls back to action=deny redirect-to.
export function buildProxyRedirectCommand({ isolirUrl, publicIp, osVersion = defaultRouterOsVersion }) {
    const profile = getRouterOsProfile(osVersion);
    const dstFilter = isIpAddress(publicIp) ? ` dst-address=!${publicIp}` : '';
    const v6Cmd = `/ip proxy access add action=deny redirect-to=${quote(isolirUrl)} comment="DENY OTHER THAN THE ISOLIR IP THAT GOES TO THE WEB PROXY BY VIZBILL"${dstFilter} local-port=8097;`;
    const v7Cmd = `/ip proxy access add action=redirect action-data=${quote(isolirUrl)} comment="DENY OTHER THAN THE ISOLIR IP THAT GOES TO THE WEB PROXY BY VIZBILL"${dstFilter} local-port=8097;`;

    if (profile.major === 6) {
        return v6Cmd;
    }
    if (profile.messageAuth) {
        return v7Cmd;
    }
    return `:do { [[:parse ${quote(v7Cmd)}]] } on-error={ [[:parse ${quote(v6Cmd)}]] };`;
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
    L.push(`# Periksa versi router dengan /system resource print; pilih kelompok yang mencakup versi router.`);
    L.push(`#############################################################`);
    L.push(`/system identity set name=${quote(name)};`);
    L.push(`/ip dns set allow-remote-requests=yes;`);
    L.push(``);

    L.push(`### 1. USER API (MONITORING & DISABLE/ENABLE KONEKSI PELANGGAN) ###`);
    L.push(`:if ([:len [/user group find name="VIZBILL-API"]] = 0) do={ /user group add name="VIZBILL-API" policy=read,write,api,test } else={ /user group set [find name="VIZBILL-API"] policy=read,write,api,test };`);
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
    L.push(`/radius add address=${radiusIsIp ? radiusIp : quote(radiusIp)}${vpnOn ? ` src-address=${nasItem.vpn_ip}` : ''} comment="VIZBILLRADIUS" authentication-port=1812 accounting-port=1813 secret="${secret}" service=ppp,hotspot timeout=3s${osProfile.messageAuth ? ' require-message-auth=yes-for-request-resp' : ''};`);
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
        L.push(osProfile.major === 6 ? `  [[:parse ${quote(cmd)}]]` : `  ${cmd}`);
    });
    L.push(`} on-error={ :log warning "VIZBILL: Konfigurasi Hotspot dilewati (paket/profile tidak aktif)" }`);
    L.push(``);

    L.push(`### 5. PPP PROFILE ###`);
    ['APM2RADIUS', 'APM2RADIUS-Short', 'APM2RADIUS-Long'].forEach(p => L.push(`/ppp profile remove [find name="${p}"];`));
    profiles.forEach(p => L.push(`/ppp profile remove [find name="${p.name}"];`));
    profiles.forEach(p => L.push(`/ppp profile add name=${p.name} insert-queue-before=first local-address=${pool.local_address} remote-address=${quote(pool.name)} only-one=default;`));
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

    if (vpnOn) {
        L.push(`### 7. VPN OPENVPN UTAMA${backupOn ? ' + L2TP/IPSEC CADANGAN' : ''} KE SERVER VIZBILL ###`);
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

        const failover = [
            `{`,
            `:global vizbillVpnIndex`,
            `:local targetIP "${radiusIp}"`,
            `:local srcIP "${nasItem.vpn_ip}"`,
            `:local vpnIfaces [/interface find name~"^VIZBILL-VPN-"]`,
            `:local vpnCount [:len $vpnIfaces]`,
            `:if ($vpnCount > 0) do={`,
            `  :if ([:typeof $vizbillVpnIndex] != "num") do={ :set vizbillVpnIndex 0 }`,
            `  :local pingResult 0`,
            `  :do { :set pingResult [/ping $targetIP count=5 src-address=$srcIP] } on-error={ :set pingResult 0 }`,
            `  :if (($pingResult = 0) && ($vpnCount > 1)) do={`,
            `    :set vizbillVpnIndex (($vizbillVpnIndex + 1) % $vpnCount)`,
            `    :local selectedIface ($vpnIfaces->$vizbillVpnIndex)`,
            `    :local selectedName [/interface get $selectedIface name]`,
            `    :foreach i in=$vpnIfaces do={ /interface set $i disabled=yes }`,
            `    /interface set $selectedIface disabled=no`,
            `    /ip route set [find comment="STATIC ROUTE BY VIZBILL"] gateway=$selectedName`,
            `    :log warning ("VIZBILL VPN FAILOVER -> " . $selectedName)`,
            `  }`,
            `} else={ :log error "NO VIZBILL-VPN INTERFACE FOUND" }`,
            `}`,
        ].join('\n');

        L.push(`### 9. SCHEDULER FAILOVER VPN (CEK TIAP 1 MENIT; BERI WAKTU TLS TERSAMBUNG) ###`);
        L.push(`/system scheduler add interval=1m name=vizbillfailovervpn start-time=startup policy=ftp,reboot,read,write,policy,test,password,sniff,sensitive,romon on-event=${quote(failover)};`);
        L.push(``);
    }

    L.push(`#############################################################`);
    L.push(`# ${footerTitle}`);
    L.push(`#   Host API      : ${vpnOn ? nasItem.vpn_ip + ' (IP OpenVPN)' : (nasItem.nasname || '(IP router)')}`);
    L.push(`#   Port API      : ${resolvedApiPort}`);
    L.push(`#   Username API  : ${rosEscape(apiUser)}`);
    L.push(`#   Password API  : ${rosEscape(apiPass)}`);

    const script = L.join('\n');
    return force ? buildForceRouterScript({ script, nas: nasItem, osVersion }) : script;
}
// Force rebuild reserved integration entries only. Subscriber accounts and
// profile/pool bindings are preserved; preflight errors stop the outer block.
export function buildForceRouterScript({ script, nas, osVersion }) {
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
    const versionPattern = profile.major === 6 ? '^6[.]'
        : profile.messageAuth
            ? '^7[.](1[5-9]|[2-9][0-9]|[1-9][0-9][0-9]+)([.]|[a-z]| |$)'
            : '^7[.]([0-9]|1[0-4])([.]|[a-z]| |$)';
    const vpnNames = quote('^VIZBILL-VPN-([0-9]+|BACKUP-L2TP)$');
    return [
        '# FORCE SCRIPT VIZBILL - HAPUS ENTRI INTEGRASI LAMA DAN PASANG KONFIGURASI BARU',
        '# Simpan backup dahulu. Jalankan via Winbox lokal/MAC, bukan melalui VPN yang akan diganti.',
        '# VPN/RADIUS dapat terputus sementara. Akun pelanggan tidak dihapus; profil/pool diperbarui di tempat.',
        '{',
        ':local vizbillRosVersion [/system resource get version];',
        ':if (!($vizbillRosVersion ~ ' + quote(versionPattern) + ')) do={ :error "FORCE dibatalkan: kelompok RouterOS tidak sesuai. Belum ada konfigurasi yang dihapus." };',
        ':local vizbillApiIds [/user find name=' + quote(apiUser) + '];',
        ':if ([:len $vizbillApiIds] > 0) do={ :if ([/user get $vizbillApiIds group] != "VIZBILL-API") do={ :error "FORCE dibatalkan: akun API yang sama bukan milik grup VIZBILL-API. Belum ada konfigurasi yang dihapus." } };',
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
}
