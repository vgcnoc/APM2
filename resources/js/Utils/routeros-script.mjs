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
        value: 'v7-legacy', label: 'RouterOS v7.1 – v7.14',
        major: 7, messageAuth: false, experimental: false,
        note: 'OpenVPN TCP/1195, AES-256-CBC + SHA1. Tanpa parameter require-message-auth yang baru tersedia di ROS 7.15.',
    }),
    Object.freeze({
        value: 'v6', label: 'RouterOS v6 (Legacy)', major: 6, minor: null,
        messageAuth: false, experimental: false,
        note: 'OpenVPN TCP dengan sintaks cipher=aes256 khusus ROS 6.',
    }),
]);

export function getRouterOsProfile(osVersion) {
    // Preserve the old generic selection when an existing page retains state.
    let value = osVersion === 'v7' ? defaultRouterOsVersion : osVersion;
    // Accept prior per-minor IDs without expanding the visible dropdown.
    const legacyMinor = /^v7-([1-9]\d*)$/.exec(value);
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

function quote(value) {
    return '"' + String(value ?? '')
        .replace(/\\/g, '\\\\')
        .replace(/"/g, '\\"')
        .replace(/\$/g, '\\$')
        .replace(/\r?\n/g, '\\r\\n') + '"';
}

export function buildOpenVpnClientCommand({ osVersion, endpoint, index = 0, nas }) {
    const profile = getRouterOsProfile(osVersion);
    const transport = profile.major === 6 ? 'cipher=aes256' : 'protocol=tcp cipher=aes256-cbc';
    return `/interface ovpn-client add disabled=${index === 0 ? 'no' : 'yes'} connect-to=${quote(endpoint)} port=1195 name="VIZBILL-VPN-${index + 1}" profile=VIZBILLVPN user=${quote(nas.vpn_user)} password=${quote(nas.vpn_password)} mode=ip add-default-route=no ${transport} auth=sha1 certificate=none verify-server-certificate=no comment=${quote('OpenVPN NAS billing; IP tunnel: ' + nas.vpn_ip)};`;
}

// /ip proxy access only accepts allow/deny in both ROS 6 and ROS 7.
// action=redirect belongs to firewall NAT, not the web proxy access menu.
export function buildProxyRedirectCommand({ isolirUrl, publicIp }) {
    return `/ip proxy access add action=deny redirect-to=${quote(isolirUrl)} comment="DENY OTHER THAN THE ISOLIR IP THAT GOES TO THE WEB PROXY BY VIZBILL" dst-address=!${publicIp} local-port=8097;`;
}
