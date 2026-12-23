import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';

const filename = 'resources/js/Pages/Radius/OnlineUsers/Index.vue';
const source = fs.readFileSync(filename, 'utf8');

test('RADIUS online remote component compiles with gated IP action and explicit close', () => {
    const { descriptor, errors } = parse(source, { filename });
    assert.deepEqual(errors, []);
    const script = compileScript(descriptor, { id: 'ont-remote-test' });
    const template = compileTemplate({ source: descriptor.template.content, filename, id: 'ont-remote-test', compilerOptions: { bindingMetadata: script.bindings } });
    assert.deepEqual(template.errors, []);
    assert.match(source, /v-if="can_remote_ont && user\.framedipaddress"/);
    assert.match(source, /Tutup Remote/);
    assert.match(source, /target="_blank" rel="noopener noreferrer"/);
    assert.match(source, /axios\.post\('\/radius\/online-users\/ont-remote\/open', \{ session_id: user.radacctid \}/);
    assert.match(source, /axios\.post\('\/radius\/online-users\/ont-remote\/close', \{ nas_id: remote.nas_id \}/);
    assert.match(source, /remote.mode === 'public'/);
    assert.match(source, /Tanpa pembatasan IP sumber/);
    assert.match(source, /Komputer perlu memiliki rute ke IP VPN router/);
    assert.match(source, /ont_remote_proxy_enabled/);
    assert.match(source, /remote.access === 'proxy'/);
    assert.match(source, /komputer tidak memerlukan VPN/);
    assert.match(source, /props\.ont_remote_proxy_enabled && String\(nas\?\.vpn_ip \|\| ''\)\.trim\(\) !== ''/);
    assert.match(source, /Router IP publik tetap dibuka langsung/);
    assert.match(source, /Akses langsung tidak dilindungi login VIZBILL/);
    assert.match(source, /Remote lama milik akun Anda pada router yang sama akan ditutup otomatis setelah tujuan baru tervalidasi/);
    assert.match(source, /diperlukan konfirmasi Ambil Alih Remote/);
    assert.match(source, /if \(!takeover\.isConfirmed\) return/);
    assert.match(source, /take_over: true/);
    assert.match(source, /Tutup tab ONT lama sebelum membuka tujuan baru/);
    assert.doesNotMatch(source, /Tutup Remote sebelum memilih tujuan lain/);
});

function remoteAction(answers, result) {
    const calls = [];
    const dialogs = [];
    const busy = { value: false };
    const sessions = { value: [] };
    const code = source.slice(source.indexOf('async function openOntRemote(user)'), source.indexOf('async function closeOntRemote(remote)'));
    const action = new Function('props', 'remoteBusy', 'remoteSessions', 'Swal', 'axios', 'router', 'remoteError', `${code}; return openOntRemote;`)(
        { nases: [{ id: 1, nasname: '203.0.113.10' }], ont_remote_proxy_enabled: true }, busy, sessions,
        { fire: async options => { dialogs.push(options); return answers.shift() || {}; } },
        { post: async (url, body) => { calls.push({ url, body }); return result(calls.length, body); } },
        { reload: () => {} }, () => 'Synthetic error',
    );
    return { action, calls, dialogs, busy, sessions };
}

const target = { radacctid: 2, nasipaddress: '203.0.113.10', framedipaddress: '10.12.0.21' };
const confirmationNeeded = { response: { status: 422, data: { errors: { takeover_confirmation: ['Confirm takeover'] } } } };

test('canceling takeover never sends its flag or changes ownership', async () => {
    const state = remoteAction([{ isConfirmed: true }, { isConfirmed: false }], () => { throw confirmationNeeded; });
    await state.action(target);
    assert.equal(state.calls.length, 1);
    assert.equal(state.calls[0].body.take_over, undefined);
    assert.equal(state.dialogs[1].title, 'Ambil Alih Remote?');
    assert.equal(state.busy.value, false);
    assert.deepEqual(state.sessions.value, []);
});

test('takeover is sent only after a separate explicit confirmation', async () => {
    const state = remoteAction([{ isConfirmed: true }, { isConfirmed: true }], count => {
        if (count === 1) throw confirmationNeeded;
        return { data: { nas_id: 1, ip: target.framedipaddress } };
    });
    await state.action(target);
    assert.equal(state.calls.length, 2);
    assert.deepEqual(state.calls[0].body, { session_id: 2 });
    assert.deepEqual(state.calls[1].body, { session_id: 2, take_over: true });
    assert.equal(state.busy.value, false);
    assert.equal(state.sessions.value[0].ip, target.framedipaddress);
});

test('a timeout or failed write is never retried as a takeover', async () => {
    const state = remoteAction([{ isConfirmed: true }], () => { throw { response: { status: 502, data: { message: 'API timeout' } } }; });
    await state.action(target);
    assert.equal(state.calls.length, 1);
    assert.equal(state.dialogs[1].title, 'Remote belum siap');
    assert.equal(state.busy.value, false);
});

test('remote prompts use text rather than interpolated HTML and no popup auto-navigation', () => {
    const remoteCode = source.slice(source.indexOf('const remoteSessions'), source.indexOf('// Search & Filter State'));
    assert.doesNotMatch(remoteCode, /\bhtml\s*:|window\.open|location\.(href|replace)/);
    assert.match(remoteCode, /if \(!confirmation\.isConfirmed/);
    assert.match(remoteCode, /only: \['ont_remotes'\]/);
});

test('router and NAS pages expose standalone dormant preparation without applying any router configuration', () => {
    for (const file of ['resources/js/Pages/Routers/Index.vue', 'resources/js/Pages/Radius/Nas/Index.vue']) {
        assert.match(fs.readFileSync(file, 'utf8'), /<OntRemotePreparationButton \/>/);
    }
    const file = 'resources/js/Components/OntRemotePreparationButton.vue';
    const component = fs.readFileSync(file, 'utf8');
    const { descriptor, errors } = parse(component, { filename: file });
    assert.deepEqual(errors, []);
    compileScript(descriptor, { id: 'ont-preparation-test' });
    assert.doesNotMatch(component, /axios|router\.post|fetch\(/);
    assert.match(component, /navigator\.clipboard\.writeText\(script\)/);
});
