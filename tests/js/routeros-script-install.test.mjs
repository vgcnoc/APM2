import assert from 'node:assert/strict';
import test from 'node:test';
import {
    buildOpenVpnClientCommand,
    buildProxyRedirectCommand,
    buildRadiusAddCommand,
    buildRouterOsScript,
    routerOsProfiles,
} from '../../resources/js/Utils/routeros-script.mjs';

const nas = {
    nasname: '192.0.2.10', shortname: 'SYNTHETIC-ROUTER',
    api_user: 'synthetic-api', api_password: 'synthetic-api-password',
    secret: 'synthetic-radius-secret', vpn_user: 'synthetic-vpn',
    vpn_password: 'synthetic-vpn-password', vpn_ip: '10.9.0.20',
};
const base = {
    routerName: 'SYNTHETIC-ROUTER', nasItem: nas,
    serverIp: '192.0.2.1', hostname: 'billing.example.test',
    isolirUrl: 'https://billing.example.test/isolir', apiPort: 8733,
};

function assertValidVariableDeclarations(script) {
    assert.doesNotMatch(script, /:local\s+_v\b|\$_v\b/);
    // Scheduler source uses escaped CR/LF delimiters inside its quoted string.
    for (const match of script.matchAll(/:(?:local|global)\s+([^\s;\\]+)/g)) {
        assert.match(match[1], /^[A-Za-z][A-Za-z0-9]*$/, `Unquoted RouterOS variable must be alphanumeric: ${match[1]}`);
    }
}

test('variable regression guard rejects the former auto-detect declaration', () => {
    assert.throws(() => assertValidVariableDeclarations('{ :local _v [/system resource get version]; :if ($_v ~ "^6[.]") do={} }'));
});

test('auto OpenVPN, RADIUS and proxy use valid RouterOS variable names', () => {
    const commands = [
        buildOpenVpnClientCommand({ osVersion: 'auto', endpoint: '192.0.2.1', nas }),
        buildRadiusAddCommand({ osVersion: 'auto', radiusIp: '192.0.2.1', radiusIsIp: true, vpnOn: false, nasItem: nas, secret: nas.secret }),
        buildProxyRedirectCommand({ osVersion: 'auto', isolirUrl: base.isolirUrl, publicIp: '192.0.2.1' }),
    ];
    for (const command of commands) {
        assertValidVariableDeclarations(command);
        assert.match(command, /:local vizbillRosVersion \[\/system resource get version\]/);
        assert.match(command, /\$vizbillRosVersion ~/);
    }
});

for (const profile of routerOsProfiles) {
    for (const vpnOn of [false, true]) {
        for (const force of [false, true]) {
            test(`${profile.value}, ${vpnOn ? 'VPN' : 'direct IP'}, ${force ? 'force' : 'normal'} has valid variable names and completion marker`, () => {
                const script = buildRouterOsScript({
                    ...base, osVersion: profile.value, force,
                    vpn: { enabled: vpnOn, gateway: '10.9.0.1', endpoints: ['192.0.2.1', '192.0.2.2'] },
                });
                assertValidVariableDeclarations(script);
                assert.match(script, /:put "VIZBILL: konfigurasi selesai\./);
                assert.match(script, /\/ip service set api disabled=no port=8733/);
            });
        }
    }
}

test('auto failover-only script also has valid unquoted variables', () => {
    const script = buildRouterOsScript({ ...base, osVersion: 'auto', failoverOnly: true,
        vpn: { enabled: true, gateway: '10.9.0.1', endpoints: ['192.0.2.1', '192.0.2.2'] } });
    assertValidVariableDeclarations(script);
});
