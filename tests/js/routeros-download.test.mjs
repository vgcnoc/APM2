import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import { routerOsScriptFilename } from '../../resources/js/Utils/routeros-download.mjs';

test('download filename identifies router and mode and cannot auto-run on upload', () => {
    for (const mode of ['normal', 'force', 'failover', 'watchdog', 'auto', '../auto.rsc']) {
        for (const id of [14, '', '../../router.auto', '"; /system reset', 'é$router']) {
            const filename = routerOsScriptFilename(id, mode);
            assert.match(filename, /^vizbill-[A-Za-z0-9_-]+-(normal|force|failover|watchdog)\.rsc$/);
            assert.doesNotMatch(filename, /\.auto\.rsc$/);
        }
    }
    assert.equal(routerOsScriptFilename(14, 'force'), 'vizbill-14-force.rsc');
});

test('download delivers the actual selected script verbatim with a final newline and releases its object URL', async () => {
    const source = readFileSync(new URL('../../resources/js/Utils/routeros-download.mjs', import.meta.url), 'utf8').replace(/export function /g, 'function ');
    const events = [];
    let blob, timer;
    const link = { click() { events.push(['click', this.download, this.href]); }, remove() { events.push(['remove']); } };
    const context = {
        Blob,
        URL: { createObjectURL(value) { blob = value; return 'blob:local-secret'; }, revokeObjectURL(url) { events.push(['revoke', url]); } },
        document: { createElement(tag) { assert.equal(tag, 'a'); return link; }, body: { appendChild(value) { assert.equal(value, link); events.push(['append']); } } },
        setTimeout(callback, ms) { assert.equal(ms, 1000); timer = callback; },
    };
    const download = vm.runInNewContext(source + '\ndownloadRouterOsScript;', context);
    const script = '# Force\r\n{\r\n:local secret "a\\$b\\\"c";\r\n}\r\n';
    assert.equal(download(script, 14, 'force'), true);
    assert.equal(await blob.text(), script.replace(/\r\n/g, '\n'));
    assert.equal(blob.type, 'text/plain;charset=utf-8');
    assert.deepEqual(events, [['append'], ['click', 'vizbill-14-force.rsc', 'blob:local-secret'], ['remove']]);
    timer();
    assert.deepEqual(events.at(-1), ['revoke', 'blob:local-secret']);
    const count = events.length;
    assert.equal(download('', 14), false);
    assert.equal(events.length, count);
});
