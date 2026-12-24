import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import { buildSnmpSection, buildRouterOsScript, routerOsProfiles } from '../../resources/js/Utils/routeros-script.mjs';

const snmp = {
    enabled: true, username: 'vizbill-noc', auth_protocol: 'SHA',
    auth_password: ' auth $"\\secret ', priv_password: ' privacy secret ',
    interface: 'ether1-WAN', port: 161, collectors: ['10.9.0.1', '192.0.2.1'],
};
const base = {
    nasItem: { nasname: '192.0.2.10', api_user: 'noc-api', api_password: 'test-api-password', secret: 'test-radius-secret', vpn_user: 'test-vpn', vpn_password: 'test-vpn-password', vpn_ip: '10.9.0.10' },
    serverIp: '192.0.2.1', vpn: { enabled: true, gateway: '10.9.0.1', endpoints: ['192.0.2.1', '192.0.2.2'] },
};

// Decode individual RouterOS quoted literals, not JSON/JavaScript strings.
function unquoteRos(literal) {
    assert.match(literal, /^"(?:[^"\\]|\\.)*"$/);
    return literal.slice(1, -1).replace(/\\([\\"$rn])/g, (_, ch) => ({ r: '\r', n: '\n' }[ch] ?? ch));
}

for (const profile of routerOsProfiles.filter(p => p.value !== 'v6-legacy')) {
    for (const force of [false, true]) {
        test(`SNMP SHA/AES is read-only and guarded before changes: ${profile.value}, force=${force}`, () => {
            const script = buildRouterOsScript({ ...base, snmp, osVersion: profile.value, force });
            assert.ok(script.indexOf('SNMP dibatalkan: interface') < script.indexOf('/system identity set'));
            if (force) assert.ok(script.indexOf('SNMP dibatalkan: nama community') < script.indexOf('/system scheduler remove'));
            const commands = buildSnmpSection({ snmp, osVersion: profile.value }).commands;
            const community = commands.find(line => line.includes('/snmp community add'));
            assert.ok(community.includes('security=private read-access=yes write-access=no authentication-protocol=SHA1'));
            assert.ok(community.includes('encryption-protocol=AES'));
            assert.ok(community.includes('addresses=\\"10.9.0.1/32,192.0.2.1/32\\"'));
            // Parse is quoted one more time; special characters stay data in both layers.
            assert.ok(community.includes('authentication-password=\\" auth \\\\\\$\\\\\\"\\\\\\\\secret \\"'));
            assert.ok(script.includes('src-address-list="!VIZBILL-SNMP-COLLECTORS"'));
            assert.ok(script.indexOf('VIZBILL SNMP BLOCK IPv6') < script.indexOf('/snmp set enabled=yes'));
            assert.ok(script.indexOf('VIZBILL SNMP ALLOW') < script.indexOf('/snmp set enabled=yes'));
            assert.doesNotMatch(script, /\/snmp community (remove|rem)|write-access=yes|addresses="0\.0\.0\.0\/0"/);
            assert.ok(script.endsWith('}'));
        });
    }
}

test('SHA256 is emitted only behind a 7.25+ runtime guard, never silently downgraded', () => {
    const section = buildSnmpSection({ snmp: { ...snmp, auth_protocol: 'SHA256' }, osVersion: 'auto' });
    const script = buildRouterOsScript({ ...base, snmp: { ...snmp, auth_protocol: 'SHA256' }, osVersion: 'auto', force: true });
    const pattern = unquoteRos(section.preflight.find(line => line.includes('vizbillSnmpVersion ~')).match(/vizbillSnmpVersion ~ ("(?:[^"\\]|\\.)*")/)[1]);
    for (const version of ['6.49.21', '7.14', '7.20', '7.24.8']) assert.equal(new RegExp(pattern).test(version), false);
    for (const version of ['7.25', '7.25.3', '7.26rc2', '7.30']) assert.equal(new RegExp(pattern).test(version), true);
    assert.ok(script.indexOf('SNMP SHA256 memerlukan ROS 7.25+') < script.indexOf('/system scheduler remove'));
    assert.ok(section.commands.some(line => line.includes('[[:parse ') && line.includes('authentication-protocol=SHA256')));
    assert.doesNotMatch(section.commands.join('\n'), /authentication-protocol=SHA1/);
    for (const osVersion of ['v6', 'v7-legacy']) assert.throws(() => buildSnmpSection({ snmp: { ...snmp, auth_protocol: 'SHA256' }, osVersion }), /7\.25/);
    assert.throws(() => buildSnmpSection({ snmp, osVersion: 'v6-legacy' }), /6\.46/);
});

test('both SNMP version guards escape dollar anchors in RouterOS strings, including ROS 7.20.5', () => {
    const section = buildSnmpSection({ snmp: { ...snmp, auth_protocol: 'SHA256' }, osVersion: 'auto' });
    const guards = section.preflight.filter(line => /vizbillSnmp(?:Ros|Version) ~/.test(line));
    assert.equal(guards.length, 2);
    for (const guard of guards) {
        assert.doesNotMatch(guard, /(?<!\\)\$\)/, 'Bare dollar before regex closing parenthesis breaks RouterOS parsing');
        assert.match(guard, /\\\$\)/);
    }
    const line = guards.find(s => s.includes('vizbillSnmpRos ~'));
    const literals = [...line.matchAll(/~ ("(?:[^"\\]|\\.)*")/g)].map(m => unquoteRos(m[1]));
    const isV6 = new RegExp(literals[0]), supportedV6 = new RegExp(literals[1]);
    for (const version of ['6.46', '6.49.21', '7.20.5', '7.25.3']) assert.equal(isV6.test(version) && !supportedV6.test(version), false);
    for (const version of ['6.9', '6.44', '6.45.9']) assert.equal(isV6.test(version) && !supportedV6.test(version), true);
});

test('actual normal and force output uses a direct outer block, never quoted installer fragments', () => {
    for (const force of [false, true]) {
        const source = buildRouterOsScript({ ...base, snmp, osVersion: 'v7-modern', force });
        const executableLines = source.split('\n').filter(line => line.trim() && !line.trimStart().startsWith('#'));
        assert.equal(executableLines[0], '{');
        assert.equal(executableLines.at(-1), '}');
        assert.equal(executableLines.filter(line => line === '{').length, 1, 'Force must not nest the entire Normal installer');
        for (const variable of ['vizbillSnmpRos', 'vizbillSnmpIds', 'vizbillSnmpV6', 'vizbillOntNatIds', 'vizbillOntReady']) {
            assert.equal(source.split(':local ' + variable + ' ').length - 1, 1, `${variable} is checked once in a shared scope`);
        }
        assert.equal(source.split('VIZBILL: konfigurasi selesai.').length - 1, 1);
        assert.doesNotMatch(source, /vizbillInstaller|^\s*".*(?: \.|;)\s*$/m);
        assert.doesNotMatch(source, /^\s*"/m, 'Quoted source fragments must never be pasted as commands');
        assert.match(source, /# VIZBILL SNMP DIRECT BLOCK/);
        assert.match(source, /:local vizbillSnmpV6 false;/);
        assert.ok(source.indexOf(':local vizbillSnmpV6 false;') < source.indexOf(':set vizbillSnmpV6 true'));
        assert.ok(source.indexOf(':local vizbillSnmpV6 false;') > source.indexOf('\n{\n'));
        assert.ok(source.indexOf('SNMP dibatalkan: interface') < source.indexOf('/system identity set'));
        if (force) assert.ok(source.indexOf('SNMP dibatalkan: interface') < source.indexOf('/system scheduler remove'));
        assert.match(source, /:put "VIZBILL: konfigurasi selesai\./);
        assert.match(source, /\\\$\)/, 'Direct output retains escaped regex dollar anchors');
    }
});

test('direct output preserves escaped password and unicode data without an extra installer layer', () => {
    const special = ' pass $"\\ ; :error "not executable"; café ';
    const output = buildRouterOsScript({ ...base, snmp: { ...snmp, auth_password: special, priv_password: special },
        routerName: 'CCR café "test"', nasItem: { ...base.nasItem, api_password: special }, osVersion: 'auto' });
    const userCommand = output.split('\n').find(line => line.startsWith('/user add '));
    const secret = userCommand.match(/password=("(?:[^"\\]|\\.)*")/)[1];
    assert.equal(unquoteRos(secret), special);
    const identity = output.split('\n').find(line => line.startsWith('/system identity set '));
    assert.equal(unquoteRos(identity.match(/name=("(?:[^"\\]|\\.)*")/)[1]), 'CCR café "test"');
    const communityLine = output.split('\n').find(line => line.includes('/snmp community add'));
    const communityCommand = unquoteRos(communityLine.match(/\[\[:parse ("(?:[^"\\]|\\.)*")\]\]/)[1]);
    assert.equal(unquoteRos(communityCommand.match(/authentication-password=("(?:[^"\\]|\\.)*")/)[1]), special);
    assert.equal(unquoteRos(communityCommand.match(/encryption-password=("(?:[^"\\]|\\.)*")/)[1]), special);
    assert.ok(output.includes(':local vizbillRosVersion'));
});

test('API-only, VPN failover-only and disabled SNMP leave SNMP untouched', () => {
    assert.doesNotMatch(buildRouterOsScript(base), /\/snmp|SNMP-COLLECTORS/);
    assert.doesNotMatch(buildRouterOsScript({ ...base, snmp, failoverOnly: true }), /\/snmp|SNMP-COLLECTORS/);
    assert.deepEqual(buildSnmpSection({ snmp: { enabled: false } }), { preflight: [], commands: [] });
});

test('rejects unbounded collectors and malformed/incomplete SNMP settings', () => {
    for (const override of [
        { collectors: [] }, { collectors: ['0.0.0.0/0'] }, { collectors: ['127.0.0.1'] },
        { collectors: ['224.0.0.1'] }, { collectors: ['collector.example'] }, { collectors: ['::1'] },
        { port: 1161 }, { username: 'user;command' }, { interface: 'ether1\ncommand' },
        { auth_password: 'short' }, { priv_password: 'password\ncommand' }, { auth_protocol: 'MD5' },
    ]) assert.throws(() => buildSnmpSection({ snmp: { ...snmp, ...override } }));
});

test('SNMP secret loader aborts stale requests and clears secrets on close/unmount', async () => {
    const source = readFileSync(new URL('../../resources/js/Composables/useSnmpScriptConfig.js', import.meta.url), 'utf8');
    const pending = [];
    let unmount;
    const context = {
        ref: value => ({ value }), onUnmounted: callback => { unmount = callback; }, AbortController,
        axios: { get: (url, options) => new Promise(resolve => pending.push({ url, options, resolve })) },
    };
    const loader = vm.runInNewContext(source.replace(/^import .*;\r?\n/gm, '').replace('export function', 'function') + '\nuseSnmpScriptConfig();', context);
    const first = loader.load(1);
    const second = loader.load(2);
    assert.equal(pending[0].options.signal.aborted, true);
    pending[1].resolve({ data: { snmp } });
    assert.equal(await second, true);
    assert.equal(loader.readyNasId.value, '2');
    pending[0].resolve({ data: { snmp: { ...snmp, username: 'wrong-router' } } });
    assert.equal(await first, false);
    assert.equal(loader.config.value.username, 'vizbill-noc');
    unmount();
    assert.equal(loader.config.value, null);
    assert.equal(loader.readyNasId.value, null);
    const third = loader.load(3);
    loader.clear();
    pending[2].resolve({ data: { snmp } });
    assert.equal(await third, false);
    assert.equal(loader.config.value, null);
});

for (const [page, entry, output] of [['Routers', 'buildRouterScript', 'generatedRouterScript'], ['Radius/Nas', 'generateScript', 'generatedScript']]) {
    test(`${page} passes SNMP config to generator only after credentials for the selected NAS are ready`, () => {
        const source = readFileSync(new URL(`../../resources/js/Pages/${page}/Index.vue`, import.meta.url), 'utf8');
        const start = source.indexOf(`function ${entry}(`);
        const code = source.slice(start, source.indexOf('\n}', start) + 2) + `\n${entry}();`;
        const nas = { ...base.nasItem, id: 1, noc_protocol: 'snmp' };
        const context = {
            props: { ...base, nas: { data: [nas] } }, window: { location: { hostname: 'billing.example' } },
            activeScriptRouter: { value: { name: 'Test Router', nas_id: 1, nas, noc_protocol: 'snmp' } },
            selectedNasId: { value: 1 }, scriptOsVersion: { value: 'auto' }, selectedOs: { value: 'auto' },
            isBackupWatchdogScript: { value: false }, isFailoverOnly: { value: false }, isForceScript: { value: false },
            isScriptCopied: { value: false }, scriptSnmpLoading: { value: false },
            scriptSnmpReadyNasId: { value: '1' }, scriptSnmpConfig: { value: snmp },
            [output]: { value: '' }, buildRouterOsScript,
            Swal: { fire: message => assert.fail(message.text) },
        };
        vm.runInNewContext(code, context);
        assert.match(context[output].value, /\/snmp set enabled=yes/);
        assert.doesNotMatch(context[output].value, /vizbillInstaller|^\s*"/m);
        context.scriptSnmpReadyNasId.value = '2';
        vm.runInNewContext(code, context);
        assert.equal(context[output].value, '');
        context.isFailoverOnly.value = true;
        vm.runInNewContext(code, context);
        assert.ok(context[output].value.length > 0);
        assert.doesNotMatch(context[output].value, /\/snmp/);
    });
}
