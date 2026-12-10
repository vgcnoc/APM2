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
    for (const osVersion of routerOsProfiles.map(profile => profile.value)) {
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

    test(page + ' minor-version selector and explanatory note compile', () => {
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

test('profiles cover every stable minor up to the verified latest release without changing the 7.20 default', () => {
    assert.equal(defaultRouterOsVersion, 'v7-20');
    assert.equal(routerOsReleaseSnapshot.latestStable, '7.25.3');
    assert.equal(routerOsReleaseSnapshot.latestLongTerm, '7.24.8');
    assert.equal(routerOsReleaseSnapshot.latestStableMinor, 25);
    assert.equal(routerOsProfiles.length, 27);
    assert.equal(new Set(routerOsProfiles.map(profile => profile.value)).size, 27);
    assert.equal(getRouterOsProfile('v7').value, defaultRouterOsVersion);
    for (let minor = 1; minor <= 25; minor++) {
        const profile = getRouterOsProfile('v7-' + minor);
        assert.ok(profile.label.startsWith('RouterOS 7.' + minor + '.x'));
        assert.equal(profile.messageAuth, minor >= 15);
        assert.equal(profile.experimental, false);
    }
    assert.match(getRouterOsProfile('v7-25').label, /Stable 7\.25\.3/);
    assert.match(getRouterOsProfile('v7-24').label, /Long-term 7\.24\.8/);
    assert.throws(() => getRouterOsProfile('v7-0'), /Pilih RouterOS/);
    assert.throws(() => getRouterOsProfile('v7-26'), /Pilih RouterOS/);
    assert.throws(() => getRouterOsProfile('v7-99'), /Pilih RouterOS/);
});

test('latest release candidate is explicit testing with a warning, never an implied stable default', () => {
    const profile = getRouterOsProfile('v7-26rc2');
    assert.equal(routerOsReleaseSnapshot.latestTesting, '7.26rc2');
    assert.equal(profile.experimental, true);
    assert.match(profile.label, /7\.26rc2 \(Testing \/ Lab\)/);
    assert.match(profile.note, /TESTING: belum stabil; hanya untuk pengujian\/lab/);
    assert.notEqual(profile.value, defaultRouterOsVersion);
    assert.equal(getRouterOsProfile(defaultRouterOsVersion).experimental, false);
    for (const [page, entry, outputName] of sources) {
        const script = generate(page, entry, outputName, profile.value);
        assert.match(script, /# TESTING: belum stabil/);
    }
});

test('newer profiles do not guess a TLS-crypt or GCM setup absent on the server', () => {
    for (const osVersion of routerOsProfiles.filter(profile => profile.major === 7 && profile.minor >= 17).map(profile => profile.value)) {
        const command = buildOpenVpnClientCommand({ osVersion, endpoint: 'vpn.test', nas });
        assert.match(command, /cipher=aes256-cbc auth=sha1/);
        assert.doesNotMatch(command, /cipher=\S*gcm|auth=sha384|tls-crypt=/);
        assert.match(getRouterOsProfile(osVersion).note, /server VPS belum menggunakannya/);
    }
});
