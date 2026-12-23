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
    assert.match(source, /Remote akun lain tidak diambil alih/);
    assert.match(source, /Tutup tab ONT lama sebelum membuka tujuan baru/);
    assert.doesNotMatch(source, /Tutup Remote sebelum memilih tujuan lain/);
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
