import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';
import { buildOpenVpnClientCommand, buildProxyRedirectCommand, buildForceRouterScript, buildRouterOsScript, buildVpnFailoverWatchdog, defaultRouterOsVersion, getRouterOsProfile, routerOsProfiles, routerOsReleaseSnapshot } from '../../resources/js/Utils/routeros-script.mjs';

const nas = {
    id: 1, shortname: 'TEST-ROUTER', secret: 'test-secret',
    vpn_user: 'test-vpn', vpn_password: 'test-password', vpn_ip: '10.9.0.10',
    api_user: 'test-api', api_password: 'test-api-password',
};
const sources = [
    ['Routers', 'buildRouterScript', 'generatedRouterScript'],
    ['Radius/Nas', 'generateScript', 'generatedScript'],
];
const previousSelections = [
    'v7',
    'universal',
    'v6-modern',
    ...Array.from({ length: 50 }, (_, index) => 'v6-' + index),
    ...Array.from({ length: routerOsReleaseSnapshot.latestStableMinor }, (_, index) => 'v7-' + (index + 1)),
    'v7-26rc2',
];

function generate(page, entry, outputName, osVersion, overrides = {}, force = false, failoverOnly = false) {
    const source = readFileSync(new URL('../../resources/js/Pages/' + page + '/Index.vue', import.meta.url), 'utf8');
    const extract = name => {
        const start = source.indexOf('function ' + name + '(');
        assert.notEqual(start, -1);
        const end = source.indexOf('\n}', start);
        return source.slice(start, end + 2);
    };
    const output = { value: '' };
    const context = {
        props: {
            serverIp: '139.190.109.74',
            nas: { data: [nas] },
            vpn: { enabled: true, gateway: '10.9.0.1', endpoints: ['139.190.109.74', 'vpn-backup.test'] },
            isolirUrl: 'https://vizbill.viruzs.net/isolir',
            ...overrides,
        },
        window: { location: { hostname: 'vizbill.viruzs.net' } },
        activeScriptRouter: { value: { name: nas.shortname, nas } },
        selectedNasId: { value: nas.id },
        scriptOsVersion: { value: osVersion },
        selectedOs: { value: osVersion },
        isForceScript: { value: force },
        isFailoverOnly: { value: failoverOnly },
        isBackupWatchdogScript: { value: false },
        scriptSnmpConfig: { value: null },
        scriptSnmpReadyNasId: { value: null },
        scriptSnmpLoading: { value: false },
        isScriptCopied: { value: false },
        Swal: { fire: options => { throw new Error(options.text || 'Unexpected alert'); } },
        [outputName]: output,
        buildOpenVpnClientCommand, buildProxyRedirectCommand, buildForceRouterScript, buildRouterOsScript, getRouterOsProfile,
    };
    vm.runInNewContext(extract(entry) + '\n' + entry + '();', context);
    return output.value;
}

for (const [page, entry, outputName] of sources) {
    for (const osVersion of [...routerOsProfiles.map(profile => profile.value), ...previousSelections]) {
        test(page + ' generates the correct OpenVPN dialect for ' + osVersion, () => {
            const script = generate(page, entry, outputName, osVersion);
            const profile = getRouterOsProfile(osVersion);
            assert.ok(script.includes('# VIZBILL RADIUS - ' + profile.label + ' - Router:'));
            const lines = script.split('\n');
            if (profile.autoDetect) {
                const autoVpnLines = lines.filter(line => line.includes('/interface ovpn-client add '));
                assert.equal(autoVpnLines.length, 2);
                for (const line of autoVpnLines) {
                    assert.match(line, /\{ :local vizbillRosVersion \[\/system resource get version\]/);
                    assert.ok(line.includes('cipher=aes256 auth=sha1 certificate=none'));
                    assert.ok(line.includes('protocol=tcp cipher=aes256-cbc auth=sha1 certificate=none verify-server-certificate=no'));
                }
                const autoRadius = lines.find(line => line.includes('/radius add '));
                assert.ok(autoRadius);
                assert.ok(autoRadius.includes('require-message-auth=yes-for-request-resp'));
                return;
            }
            const commands = lines.filter(line => line.startsWith('/interface ovpn-client add '));
            assert.equal(commands.length, 2);
            assert.match(commands[0], /disabled=no .*port=1195 .*mode=ip add-default-route=no/);
            assert.match(commands[1], /disabled=yes .*name="VIZBILL-VPN-2"/);
            for (const command of commands) {
                assert.match(command, /auth=sha1 certificate=none/);
                if (profile.major === 6) {
                    assert.match(command, /cipher=aes256 /);
                    assert.doesNotMatch(command, /protocol=|aes256-cbc|verify-server-certificate=/);
                } else if (profile.messageAuth) {
                    assert.match(command, /protocol=tcp cipher=aes256-cbc auth=sha1 certificate=none verify-server-certificate=no/);
                    assert.doesNotMatch(command, /cipher=aes256 /);
                } else {
                    // v7.0-v7.14 omits protocol=tcp (added in 7.4, default TCP) & verify-server-certificate (default no).
                    assert.match(command, /cipher=aes256-cbc auth=sha1 certificate=none/);
                    assert.doesNotMatch(command, /protocol=|verify-server-certificate=|cipher=aes256 /);
                }
            }
            const radius = lines.find(line => line.startsWith('/radius add '));
            if (profile.messageAuth) {
                assert.match(radius, /require-message-auth=yes-for-request-resp/);
            } else {
                assert.doesNotMatch(radius, /require-message-auth=/);
            }
            assert.doesNotMatch(radius, /require-message-auth=no/);
        });

        test(page + ' proxy uses valid syntax before VPN for ' + osVersion, () => {
            const script = generate(page, entry, outputName, osVersion);
            const profile = getRouterOsProfile(osVersion);
            if (profile.autoDetect) {
                assert.match(script, /action=redirect action-data=\\"https:\/\/vizbill\.viruzs\.net\/isolir\\"/);
                assert.match(script, /action=deny redirect-to=\\"https:\/\/vizbill\.viruzs\.net\/isolir\\"/);
                assert.ok(script.indexOf('/ip proxy set enabled=yes') < script.indexOf('/interface ovpn-client add'));
            } else if (profile.major === 6) {
                assert.match(script, /\/ip proxy access add action=deny redirect-to="https:\/\/vizbill\.viruzs\.net\/isolir"/);
                assert.doesNotMatch(script, /\/ip proxy access add action=redirect|action-data=/);
                assert.ok(script.indexOf('/ip proxy access add') < script.indexOf('/interface ovpn-client add'));
            } else if (profile.messageAuth) {
                assert.match(script, /\/ip proxy access add action=redirect action-data="https:\/\/vizbill\.viruzs\.net\/isolir"/);
                assert.doesNotMatch(script, /action=deny redirect-to=/);
                assert.ok(script.indexOf('/ip proxy access add') < script.indexOf('/interface ovpn-client add'));
            } else {
                // v7-legacy (7.0-7.14) tries v7.10+ action=redirect action-data first, falling back to v7.0-v7.9 redirect-to.
                assert.match(script, /action=redirect action-data=\\"https:\/\/vizbill\.viruzs\.net\/isolir\\"/);
                assert.match(script, /action=deny redirect-to=\\"https:\/\/vizbill\.viruzs\.net\/isolir\\"/);
                assert.ok(script.indexOf('/ip proxy set enabled=yes') < script.indexOf('/interface ovpn-client add'));
            }
        });
    }

    test(page + ' gives TLS time and does not cycle a lone VPN endpoint', () => {
        const script = generate(page, entry, outputName, 'v7');
        assert.match(script, /\/system scheduler add interval=20s name=vizbillfailovervpn/);
        assert.ok(script.includes('(\\$vizbillVpnFailures >= 2) && ([:len \\$vpnNames] > 1)'));
        assert.ok(script.includes(':set vizbillVpnCooldown 3'));
        assert.doesNotMatch(script, /interval=10s/);
    });

    test(page + ' public-IP mode does not install VPN', () => {
        const script = generate(page, entry, outputName, 'v7', { vpn: { enabled: false } });
        assert.doesNotMatch(script, /\/interface ovpn-client add |\/system scheduler add /);
        assert.match(script, /\/radius add address=139\.190\.109\.74 comment=/);
    });

    test(page + ' grouped selector and explanatory note compile', () => {
        const file = new URL('../../resources/js/Pages/' + page + '/Index.vue', import.meta.url);
        const source = readFileSync(file, 'utf8');
        const { descriptor, errors } = parse(source);
        assert.deepEqual(errors, []);
        assert.doesNotThrow(() => compileScript(descriptor, { id: 'routeros' }));
        assert.deepEqual(compileTemplate({ source: descriptor.template.content, filename: file.pathname, id: 'routeros' }).errors, []);
        assert.match(source, /v-for="profile in routerOsProfiles"/);
        assert.match(source, /getRouterOsProfile\((scriptOsVersion|selectedOs)\).note/);
        assert.match(source, /const (scriptOsVersion|selectedOs) = ref\(defaultRouterOsVersion\)/);
    });

    test(page + ' prior minor selections map cleanly to modern or legacy group', () => {
        const commands = selection => generate(page, entry, outputName, selection)
            .split('\n').filter(line => line && !line.startsWith('#'));
        const legacy = commands('v7-legacy');
        const modern = commands('v7-modern');
        const v6Modern = commands('v6');
        const v6Legacy = commands('v6-legacy');
        const autoCmds = commands('auto');
        for (const selection of previousSelections) {
            const p = getRouterOsProfile(selection);
            if (p.autoDetect) {
                assert.deepEqual(commands(selection), autoCmds);
            } else if (p.major === 6) {
                assert.deepEqual(commands(selection), p.minorRange === 'legacy' ? v6Legacy : v6Modern);
            } else {
                assert.deepEqual(commands(selection), p.messageAuth ? modern : legacy);
            }
        }
    });
}

test('VPN arguments escape quotes, backslashes, dollar signs and line breaks', () => {
    const command = buildOpenVpnClientCommand({
        osVersion: 'v7', endpoint: 'vpn.test', nas: { ...nas, vpn_user: 'a"$b', vpn_password: 'A"B$C\\D\r\nE' },
    });
    assert.ok(command.includes('user="a\\"\\$b"'));
    assert.ok(command.includes('password="A\\"B\\$C\\\\D\\r\\nE"'));
    assert.equal(command.split('\n').length, 1);
});

for (const [page, entry, outputName] of sources) {
    for (const osVersion of routerOsProfiles.map(p => p.value)) {
        test(`${page} additive failover ${osVersion} preserves primary and customer configuration`, () => {
            const script = generate(page, entry, outputName, osVersion, {}, false, true);
            assert.match(script, /^# VIZBILL FAILOVER VPN SAJA/);
            assert.match(script, /\/interface ovpn-client add disabled=yes .*name=\\?"VIZBILL-VPN-2\\?"/);
            assert.doesNotMatch(script, /\/interface ovpn-client add disabled=no|\/user |\/radius (add|remove|set)|\/ip firewall|\/ppp secret|\/ip hotspot|\/interface .* remove|\/system scheduler remove/);
            const firstWrite = script.indexOf(':if ([:len $backupIds] = 0) do=');
            for (const guard of ['kelompok RouterOS tidak sesuai', 'akun NAS tidak sesuai', 'endpoint VPN utama berbeda', 'route RADIUS VIZBILL tidak sesuai', 'bukan backup NAS ini', 'scheduler failover duplikat']) assert.ok(script.indexOf(guard) < firstWrite, guard);
            assert.match(script, /policy=read,write,test/);
            assert.doesNotMatch(script, /policy=.*(?:sensitive|password|reboot|romon)/);
            assert.match(script, /password="test-password"/);
            assert.ok(script.includes('interface=\\$activeName'));
        });
    }
}

test('watchdog derives the selected tunnel from enabled interfaces and probes that tunnel only', () => {
    const script = buildVpnFailoverWatchdog({ gateway: '10.9.0.1', sourceIp: nas.vpn_ip, interfaceNames: ['VIZBILL-VPN-1', 'VIZBILL-VPN-2'] });
    assert.doesNotMatch(script, /vizbillVpnIndex|find name~|find where name~/);
    assert.match(script, /\/ping address=10\.9\.0\.1 src-address=10\.9\.0\.10 interface=\$activeName/);
    assert.ok(script.indexOf('/interface disable [find where name=$activeName]') < script.indexOf('/interface enable [find where name=$nextName]'));
    assert.match(script, /:set vizbillVpnCooldown 3/);
    assert.match(script, /:set vizbillVpnFailures 0/);
    assert.match(script, /comment="STATIC ROUTE BY VIZBILL" and dst-address=10\.9\.0\.1\/32/);
});

test('additive failover refuses single/duplicate endpoints, public mode and Force mode', () => {
    for (const vpn of [{ enabled: false }, { enabled: true, gateway: '10.9.0.1', endpoints: ['same', 'same'] }, { enabled: true, gateway: '10.9.0.1', endpoints: ['one'] }]) {
        assert.throws(() => buildRouterOsScript({ nasItem: nas, osVersion: 'v7', vpn, failoverOnly: true }), /Failover VPN|mode VPN/);
    }
    assert.throws(() => buildRouterOsScript({ nasItem: nas, vpn: { enabled: true }, force: true, failoverOnly: true }), /nonaktifkan Force/);
});

test('unsupported OS selections fail explicitly, not with a guessed cipher', () => {
    assert.throws(() => buildOpenVpnClientCommand({ osVersion: 'v8', endpoint: 'vpn.test', nas }), /Pilih RouterOS/);
});

test('proxy URL values are quoted safely for v6, v7-legacy, and v7-modern', () => {
    const v6Cmd = buildProxyRedirectCommand({ osVersion: 'v6', publicIp: '139.190.109.74', isolirUrl: 'https://vpn.test/isolir?ref=$test' });
    assert.ok(v6Cmd.includes('action=deny redirect-to="https://vpn.test/isolir?ref=\\$test"'));
    const v7ModernCmd = buildProxyRedirectCommand({ osVersion: 'v7-modern', publicIp: '139.190.109.74', isolirUrl: 'https://vpn.test/isolir?ref=$test' });
    assert.ok(v7ModernCmd.includes('action=redirect action-data="https://vpn.test/isolir?ref=\\$test"'));
    const v7LegacyCmd = buildProxyRedirectCommand({ osVersion: 'v7-legacy', publicIp: '139.190.109.74', isolirUrl: 'https://vpn.test/isolir?ref=$test' });
    assert.ok(v7LegacyCmd.includes(':do { [[:parse ') && v7LegacyCmd.includes('action=redirect action-data=\\"') && v7LegacyCmd.includes('action=deny redirect-to=\\"'));
});

test('selector exposes auto-detect plus explicit v7 and v6 profiles and preserves prior version IDs', () => {
    assert.equal(defaultRouterOsVersion, 'auto');
    assert.equal(routerOsReleaseSnapshot.latestStable, '7.25.3');
    assert.equal(routerOsReleaseSnapshot.latestLongTerm, '7.24.8');
    assert.equal(routerOsReleaseSnapshot.latestStableMinor, 25);
    assert.deepEqual(routerOsProfiles.map(profile => profile.value), ['auto', 'v7-modern', 'v7-legacy', 'v6', 'v6-legacy']);
    assert.equal(getRouterOsProfile('auto').autoDetect, true);
    assert.equal(getRouterOsProfile('universal').value, 'auto');
    assert.equal(getRouterOsProfile('v7').value, 'v7-modern');
    assert.equal(getRouterOsProfile('v6-modern').value, 'v6');
    for (let minor = 0; minor <= 49; minor++) {
        const profile = getRouterOsProfile('v6-' + minor);
        assert.equal(profile.value, minor >= 44 ? 'v6' : 'v6-legacy');
        assert.equal(profile.major, 6);
    }
    for (let minor = 0; minor <= 25; minor++) {
        const profile = getRouterOsProfile('v7-' + minor);
        assert.equal(profile.value, minor >= 15 ? 'v7-modern' : 'v7-legacy');
        assert.equal(profile.messageAuth, minor >= 15);
        assert.equal(profile.experimental, false);
    }
    assert.match(getRouterOsProfile('v7-25').note, /Stable 7\.25\.3/);
    assert.match(getRouterOsProfile('v7-24').note, /Long-term 7\.24\.8/);
    assert.throws(() => getRouterOsProfile('v7-26'), /Pilih RouterOS/);
    assert.throws(() => getRouterOsProfile('v7-99'), /Pilih RouterOS/);
});

test('prior release-candidate ID retains its warning without adding another visible script group', () => {
    const profile = getRouterOsProfile('v7-26rc2');
    assert.equal(routerOsReleaseSnapshot.latestTesting, '7.26rc2');
    assert.equal(profile.experimental, true);
    assert.match(profile.label, /7\.26rc2 \(Testing \/ Lab\)/);
    assert.match(profile.note, /TESTING: belum stabil; hanya untuk pengujian\/lab/);
    assert.notEqual(profile, getRouterOsProfile(defaultRouterOsVersion));
    assert.equal(routerOsProfiles.some(profile => profile.experimental), false);
    assert.equal(getRouterOsProfile(defaultRouterOsVersion).experimental, false);
    for (const [page, entry, outputName] of sources) {
        const script = generate(page, entry, outputName, 'v7-26rc2');
        assert.match(script, /# TESTING: belum stabil/);
    }
});

test('newer profiles do not guess a TLS-crypt or GCM setup absent on the server', () => {
    for (const osVersion of ['v7-modern', ...Array.from({ length: 9 }, (_, index) => 'v7-' + (17 + index)), 'v7-26rc2']) {
        const command = buildOpenVpnClientCommand({ osVersion, endpoint: 'vpn.test', nas });
        assert.match(command, /cipher=aes256-cbc auth=sha1/);
        assert.doesNotMatch(command, /cipher=\S*gcm|auth=sha384|tls-crypt=/);
        assert.match(getRouterOsProfile(osVersion).note, /server VPS belum menggunakannya/);
    }
});
for (const profile of routerOsProfiles) {
    for (const [page, entry, outputName] of sources) {
        test(page + ' force mode safely replaces integration entries for ' + profile.value, () => {
            const script = generate(page, entry, outputName, profile.value, {}, true);
            assert.match(script, /^# FORCE SCRIPT VIZBILL/);
            assert.ok(script.endsWith('\n}'));
            const cleanup = script.indexOf('/system scheduler remove');
            assert.ok(script.indexOf('kelompok RouterOS tidak sesuai') < cleanup);
            assert.ok(script.indexOf('bukan milik grup VIZBILL-API') < cleanup);
            assert.match(script, /:local vizbillApiIds \[\/user find name="test-api"\]/);
            assert.match(script, /:if \(\[:len \$vizbillApiIds\] > 0\) do=\{ \/user remove \$vizbillApiIds \}/);
            assert.match(script, /\/radius remove \[find comment="VIZBILLRADIUS"\]/);
            assert.doesNotMatch(script, /find comment~|find name~"APM2|find list=APM2/);
            assert.doesNotMatch(script, /\/system reset|\/ppp secret remove|\/ip hotspot user remove|\/interface (ethernet|bridge) remove|remove \[find\s*\]/);
            assert.doesNotMatch(script, /\/ppp profile remove|\/ip hotspot user profile remove|\/ip pool remove/);
            assert.match(script, /\/ppp profile set \[\/ppp profile find name="VIZBILLRADIUS"\]/);
            if (profile.major === 6 || profile.autoDetect) {
                assert.match(script, /\[\[:parse ".*\/ip hotspot user profile set \[\/ip hotspot user profile find name=\\"VIZBILLRADIUS\\"\]/);
            } else {
                assert.match(script, /\/ip hotspot user profile set \[\/ip hotspot user profile find name="VIZBILLRADIUS"\]/);
            }
            assert.match(script, /\/ip pool set/);
            assert.ok(script.indexOf('/interface ovpn-client remove') < script.indexOf('/interface ovpn-client add'));
            const vpnLine = script.split('\n').find(line => line.includes('/interface ovpn-client add'));
            assert.ok(vpnLine);
            if (profile.autoDetect) {
                assert.ok(vpnLine.includes('cipher=aes256 auth=sha1 certificate=none'));
                assert.ok(vpnLine.includes('protocol=tcp cipher=aes256-cbc auth=sha1 certificate=none verify-server-certificate=no'));
            } else if (profile.major === 6) {
                assert.ok(vpnLine.includes('cipher=aes256 auth=sha1 certificate=none'));
                assert.doesNotMatch(vpnLine, /verify-server-certificate=|protocol=/);
            } else if (profile.messageAuth) {
                assert.ok(vpnLine.includes('protocol=tcp cipher=aes256-cbc auth=sha1 certificate=none verify-server-certificate=no'));
            } else {
                assert.ok(vpnLine.includes('cipher=aes256-cbc auth=sha1 certificate=none'));
                assert.doesNotMatch(vpnLine, /verify-server-certificate=|protocol=/);
            }
            const deletes = script.split('\n').filter(line => /^\/.* (remove|rem) /.test(line));
            assert.equal(deletes.length, 10);
            for (const line of deletes) assert.match(line, /VIZBILL|vizbillfailovervpn/);
        });
    }

    test('force preflight validates the selected ROS family for ' + profile.value, () => {
        const script = generate('Routers', 'buildRouterScript', 'generatedRouterScript', profile.value, {}, true);
        const pattern = script.match(/vizbillRosVersion ~ "([^"]+)"/)[1].replace(/\\\$/g, '$');
        const accepts = new RegExp(pattern);
        if (profile.autoDetect) {
            for (const v of ['6.38.7 (stable)', '6.43.16 (long-term)', '6.49.24 (long-term)', '7.0.8 (stable)', '7.14.3 (stable)', '7.15.3 (stable)', '7.25.3 (stable)', '7.26rc2 (testing)', '8.0 (stable)']) {
                assert.equal(accepts.test(v), true, v);
            }
            return;
        }
        for (const [version, group] of [
            ['6.42.12 (stable)', 'v6-legacy'], ['6.43.16 (long-term)', 'v6-legacy'],
            ['6.44 (stable)', 'v6'], ['6.49.24 (long-term)', 'v6'],
            ['7.0.8 (stable)', 'v7-legacy'], ['7.1 (stable)', 'v7-legacy'],
            ['7.9.2 (stable)', 'v7-legacy'], ['7.14.3 (stable)', 'v7-legacy'],
            ['7.15.3 (stable)', 'v7-modern'], ['7.20 (stable)', 'v7-modern'],
            ['7.25.3 (stable)', 'v7-modern'], ['7.26rc2 (testing)', 'v7-modern'],
            ['8.1 (stable)', 'unsupported'],
        ]) assert.equal(accepts.test(version), group === profile.value, version);
    });
}

test('force generation refuses protected or incomplete API/RADIUS/VPN credentials', () => {
    const script = generate('Routers', 'buildRouterScript', 'generatedRouterScript', 'v7-modern');
    for (const changes of [
        { api_user: 'admin' }, { api_user: ' Admin ' }, { api_user: 'api\ninjected' },
        { api_password: '' }, { secret: '' }, { vpn_password: '' }, { vpn_user: '' },
    ]) {
        assert.throws(() => buildForceRouterScript({ script, nas: { ...nas, ...changes }, osVersion: 'v7-modern' }), /Force Script/);
    }
    assert.throws(() => buildForceRouterScript({ script: '', nas, osVersion: 'v7-modern' }), /Force Script/);
});

test('normal mode remains a normal script and does not gain force preflight/cleanup', () => {
    const script = generate('Routers', 'buildRouterScript', 'generatedRouterScript', 'v7-modern');
    assert.doesNotMatch(script, /FORCE SCRIPT VIZBILL|vizbillApiIds|FORCE dibatalkan/);
});

test('force direct-IP mode rebuilds RADIUS without adding an unwanted VPN client', () => {
    const script = generate('Routers', 'buildRouterScript', 'generatedRouterScript', 'v7-modern', { vpn: { enabled: false } }, true);
    assert.match(script, /\/radius add address=139\.190\.109\.74/);
    assert.doesNotMatch(script, /\/interface ovpn-client add/);
    assert.doesNotMatch(script, /\/interface (ovpn-client|sstp-client|l2tp-client) remove|\/system scheduler remove|\/ip route remove/);
});

test('Force Script UI is pale red, explicit, and has a visible disruption warning on both pages', () => {
    for (const page of ['Routers', 'Radius/Nas']) {
        const source = readFileSync(new URL('../../resources/js/Pages/' + page + '/Index.vue', import.meta.url), 'utf8');
        assert.match(source, /@click="toggleForceScript"/);
        assert.match(source, /:aria-pressed="isForceScript"/);
        assert.match(source, /text-rose-700 bg-rose-50 border border-rose-200/);
        assert.match(source, /v-if="isForceScript" role="alert"/);
        assert.match(source, /Simpan backup dan jalankan via Winbox lokal\/MAC/);
        assert.match(source, /'Salin Force Script'/);
    }
});

test('isolir NAT redirects HTTP port 80 only, guards hotspot/proxy blocks, escapes L2TP backup, and handles hostname serverIp', () => {
    const script = buildRouterOsScript({
        routerName: 'RTR"$1',
        nasItem: { ...nas, vpn_user: 'u"$1', vpn_password: 'p"$1\\x' },
        osVersion: 'v7-modern',
        serverIp: 'billing.example.com',
        vpn: {
            enabled: true,
            gateway: '',
            endpoints: ['139.190.109.74'],
            backup: { enabled: true, l2tp_enabled: true, endpoint: 'backup.example.com', ipsec_secret: 'sec"$1' },
        },
        isolirUrl: 'https://isolir.example.com/blocked',
    });
    assert.match(script, /\/system identity set name="RTR\\"\\\$1"/);
    assert.match(script, /dst-address=10\.9\.0\.1\/32/);
    assert.match(script, /\/ip firewall nat add action=redirect chain=dstnat comment=VIZBILLISOLIR dst-address-list=!VIZBILLBYPASS dst-port=80 protocol=tcp/);
    assert.doesNotMatch(script, /dst-port=80,443/);
    assert.match(script, /dst-address-list=!VIZBILLBYPASS dst-port=!53,5353 protocol=udp/);
    assert.match(script, /list=VIZBILLBYPASS/g);
    assert.ok(script.includes('address="isolir.example.com"'));
    assert.doesNotMatch(script, /dst-address=!billing\.example\.com/);
    assert.match(script, /:do \{\n  \/ip hotspot profile set/);
    assert.match(script, /:do \{\n  \/ip proxy set enabled=yes port=8097;/);
    assert.match(script, /\/interface l2tp-client add .*user="u\\"\\\$1" password="p\\"\\\$1\\\\x" use-ipsec=yes ipsec-secret="sec\\"\\\$1"/);

    const directHostScript = buildRouterOsScript({
        routerName: 'DIRECT',
        nasItem: nas,
        osVersion: 'v7-modern',
        serverIp: 'billing.example.com',
        vpn: { enabled: false },
        isolirUrl: 'https://isolir.example.com/blocked',
    });
    const apiUserLine = directHostScript.split('\n').find(l => l.startsWith('/user add '));
    assert.doesNotMatch(apiUserLine, /address=billing\.example\.com/);
});

function forceToggleContext(confirmed, overrides = {}) {
    const source = readFileSync(new URL('../../resources/js/Pages/Routers/Index.vue', import.meta.url), 'utf8');
    const start = source.indexOf('async function toggleForceScript(');
    const code = source.slice(start, source.indexOf('\n}', start) + 2);
    const calls = [];
    const context = {
        isForceScript: { value: false }, isScriptModalOpen: { value: true },
        isFailoverOnly: { value: false },
        isBackupWatchdogScript: { value: false },
        activeScriptRouter: { value: { id: 1 } },
        buildRouterScript: () => calls.push('build'),
        Swal: { fire: async () => { calls.push('confirm'); return { isConfirmed: confirmed }; } },
        ...overrides,
    };
    return { context, calls, invoke: () => vm.runInNewContext(code + '\ntoggleForceScript();', context) };
}

test('canceling Force Script never switches mode or copies/runs a script', async () => {
    const { context, calls, invoke } = forceToggleContext(false);
    await invoke();
    assert.equal(context.isForceScript.value, false);
    assert.deepEqual(calls, ['confirm']);
});

test('confirmed Force Script only generates preview; switching back needs no extra prompt', async () => {
    const { context, calls, invoke } = forceToggleContext(true);
    await invoke();
    assert.equal(context.isForceScript.value, true);
    assert.deepEqual(calls, ['confirm', 'build']);
    await invoke();
    assert.equal(context.isForceScript.value, false);
    assert.deepEqual(calls, ['confirm', 'build', 'build']);
});

test('closing or changing router while confirming cannot enable force on a different target', async () => {
    for (const change of ['close', 'router']) {
        const result = forceToggleContext(true);
        result.context.Swal.fire = async () => {
            if (change === 'close') result.context.isScriptModalOpen.value = false;
            else result.context.activeScriptRouter.value = { id: 2 };
            return { isConfirmed: true };
        };
        await result.invoke();
        assert.equal(result.context.isForceScript.value, false);
        assert.deepEqual(result.calls, []);
    }
});
