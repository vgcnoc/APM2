/**
 * OpenVPN CLI compatibility: ROS 6 calls AES-CBC "aes256", ROS 7 uses
 * "aes256-cbc". ROS 6 is TCP-only and has no protocol selector.
 * Keep these settings aligned with the VIZBILL TCP/1195 server.
 * https://help.mikrotik.com/docs/spaces/ROS/pages/2031655/OpenVPN
 */
export const defaultRouterOsVersion = 'v7-20';

// Verified against MikroTik's release announcements, not a live update feed.
// https://mikrotik.com/download/changelogs?channelFilter=&versionFilter=
export const routerOsReleaseSnapshot = Object.freeze({
    checkedAt: '2026-12-10',
    latestStable: '7.25.3',
    latestStableMinor: 25,
    latestLongTerm: '7.24.8',
    latestTesting: '7.26rc2',
});

function createRouterOs7Profile(minor, { value, label, experimental = false } = {}) {
    const messageAuth = minor >= 15;
    return Object.freeze({
        value: value ?? `v7-${minor}`,
        label: label ?? `RouterOS 7.${minor}.x`,
        major: 7,
        minor,
        messageAuth,
        experimental,
        note: `${experimental ? 'TESTING: belum stabil; hanya untuk pengujian/lab. ' : ''}OpenVPN TCP/1195, AES-256-CBC. ${messageAuth
            ? 'Balasan RADIUS wajib menyertakan Message-Authenticator (ROS 7.15+).'
            : 'Tidak menambahkan parameter RADIUS yang baru tersedia di ROS 7.15.'}${minor >= 17
            ? ' TLS-crypt/GCM tidak diaktifkan karena server VPS belum menggunakannya.'
            : ''}`,
    });
}

// One entry per stable minor release; patch releases use the same CLI profile.
// RADIUS Message-Authenticator support was introduced in 7.15.
// TLS-crypt (7.17) / SHA384 (7.20) are not enabled: the current server uses
// TCP/1195, AES-256-CBC + SHA1 without TLS-crypt.
export const routerOsProfiles = Object.freeze([
    createRouterOs7Profile(26, {
        value: 'v7-26rc2',
        label: `RouterOS ${routerOsReleaseSnapshot.latestTesting} (Testing / Lab)`,
        experimental: true,
    }),
    ...Array.from({ length: routerOsReleaseSnapshot.latestStableMinor }, (_, index) => {
        const minor = routerOsReleaseSnapshot.latestStableMinor - index;
        return createRouterOs7Profile(minor, {
            label: minor === routerOsReleaseSnapshot.latestStableMinor
                ? `RouterOS 7.${minor}.x (Stable ${routerOsReleaseSnapshot.latestStable})`
                : minor === Number(routerOsReleaseSnapshot.latestLongTerm.split('.')[1])
                    ? `RouterOS 7.${minor}.x (Long-term ${routerOsReleaseSnapshot.latestLongTerm})`
                    : undefined,
        });
    }),
    Object.freeze({
        value: 'v6', label: 'RouterOS v6 (Legacy)', major: 6, minor: null,
        messageAuth: false, experimental: false,
        note: 'OpenVPN TCP dengan sintaks cipher=aes256 khusus ROS 6.',
    }),
]);

export function getRouterOsProfile(osVersion) {
    // Preserve the old generic selection when an existing page retains state.
    const value = osVersion === 'v7' ? defaultRouterOsVersion : osVersion;
    const profile = routerOsProfiles.find(item => item.value === value);
    if (!profile) throw new Error('Pilih RouterOS v6 atau versi minor v7 yang tersedia sebelum membuat script VPN.');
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
