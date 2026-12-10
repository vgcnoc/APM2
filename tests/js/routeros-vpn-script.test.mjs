import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';
import { buildOpenVpnClientCommand, buildProxyRedirectCommand, defaultRouterOsVersion, getRouterOsProfile, routerOsProfiles, routerOsReleaseSnapshot } from '../../resources/js/Utils/routeros-script.mjs';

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
    ...Array.from({ length: routerOsReleaseSnapshot.latestStableMinor }, (_, index) => 'v7-' + (index + 1)),
    'v7-26rc2',
];

function generate(page, entry, outputName, osVersion, overrides = {}) {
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
        [outputName]: output,
        buildOpenVpnClientCommand, buildProxyRedirectCommand, getRouterOsProfile,
    };
    vm.runInNewContext(extract('rosEscape') + '\n' + extract(entry) + '\n' + entry + '();', context);
    return output.value;
}

for (const [page, entry, outputName] of sources) {
    for (const osVersion of [...routerOsProfiles.map(profile => profile.value), ...previousSelections]) {
        test(page + ' generates the correct OpenVPN dialect for ' + osVersion, () => {
            const script = generate(page, entry, outputName, osVersion);
            const profile = getRouterOsProfile(osVersion);
            assert.ok(script.includes('# VIZBILL RADIUS - ' + profile.label + ' - Router:'));
            const commands = script.split('\n').filter(line => line.startsWith('/interface ovpn-client add '));
            assert.equal(commands.length, 2);
            assert.match(commands[0], /disabled=no .*port=1195 .*mode=ip add-default-route=no/);
            assert.match(commands[1], /disabled=yes .*name="VIZBILL-VPN-2"/);
            for (const command of commands) {
                assert.match(command, /auth=sha1 certificate=none verify-server-certificate=no/);
                if (osVersion === 'v6') {
                    assert.match(command, /cipher=aes256 /);
                    assert.doesNotMatch(command, /protocol=|aes256-cbc/);
                } else {
                    assert.match(command, /protocol=tcp cipher=aes256-cbc /);
                    assert.doesNotMatch(command, /cipher=aes256 /);
                }
            }
            const radius = script.split('\n').find(line => line.startsWith('/radius add '));
            if (profile.messageAuth) {
                assert.match(radius, /require-message-auth=yes-for-request-resp/);
            } else {
                assert.doesNotMatch(radius, /require-message-auth=/);
            }
            assert.doesNotMatch(radius, /require-message-auth=no/);
        });

        test(page + ' proxy uses valid syntax before VPN for ' + osVersion, () => {
            const script = generate(page, entry, outputName, osVersion);
            assert.match(script, /\/ip proxy access add action=deny redirect-to="https:\/\/vizbill\.viruzs\.net\/isolir"/);
            assert.doesNotMatch(script, /\/ip proxy access add action=redirect|action-data=/);
            assert.ok(script.indexOf('/ip proxy access add') < script.indexOf('/interface ovpn-client add'));
        });
    }

    test(page + ' gives TLS time and does not cycle a lone VPN endpoint', () => {
        const script = generate(page, entry, outputName, 'v7');
        assert.match(script, /\/system scheduler add interval=1m name=vizbillfailovervpn/);
        assert.ok(script.includes('(\\$pingResult = 0) && (\\$vpnCount > 1)'));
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

    test(page + ' groups differ only by the actual RADIUS command, not VPN settings', () => {
        const commands = selection => generate(page, entry, outputName, selection)
            .split('\n').filter(line => line && !line.startsWith('#'));
        const legacy = commands('v7-legacy');
        const modern = commands('v7-modern');
        assert.deepEqual(modern.map(line => line.replace(' require-message-auth=yes-for-request-resp', '')), legacy);
        for (const selection of previousSelections) {
            assert.deepEqual(commands(selection), getRouterOsProfile(selection).messageAuth ? modern : legacy);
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

test('unsupported OS selections fail explicitly, not with a guessed cipher', () => {
    assert.throws(() => buildOpenVpnClientCommand({ osVersion: 'v8', endpoint: 'vpn.test', nas }), /Pilih RouterOS/);
});

test('proxy URL values are quoted safely', () => {
    const command = buildProxyRedirectCommand({ publicIp: '139.190.109.74', isolirUrl: 'https://vpn.test/isolir?ref=$test' });
    assert.ok(command.includes('redirect-to="https://vpn.test/isolir?ref=\\$test"'));
});

test('selector has only three actual CLI groups and old version IDs keep their behavior', () => {
    assert.equal(defaultRouterOsVersion, 'v7-modern');
    assert.equal(routerOsReleaseSnapshot.latestStable, '7.25.3');
    assert.equal(routerOsReleaseSnapshot.latestLongTerm, '7.24.8');
    assert.equal(routerOsReleaseSnapshot.latestStableMinor, 25);
    assert.deepEqual(routerOsProfiles.map(profile => profile.value), ['v7-modern', 'v7-legacy', 'v6']);
    assert.equal(getRouterOsProfile('v7').value, defaultRouterOsVersion);
    for (let minor = 1; minor <= 25; minor++) {
        const profile = getRouterOsProfile('v7-' + minor);
        assert.equal(profile.value, minor >= 15 ? 'v7-modern' : 'v7-legacy');
        assert.equal(profile.messageAuth, minor >= 15);
        assert.equal(profile.experimental, false);
    }
    assert.match(getRouterOsProfile('v7-25').note, /Stable 7\.25\.3/);
    assert.match(getRouterOsProfile('v7-24').note, /Long-term 7\.24\.8/);
    assert.throws(() => getRouterOsProfile('v7-0'), /Pilih RouterOS/);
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
