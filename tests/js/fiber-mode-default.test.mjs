import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const page = fs.readFileSync(new URL('../../resources/js/Pages/NetworkMap/Index.vue', import.meta.url), 'utf8');
const controls = fs.readFileSync(new URL('../../resources/js/Pages/NetworkMap/MapControls.vue', import.meta.url), 'utf8');
const initialState = page.match(/const fiberMode = ref\('[a-z]+'\);/)?.[0];
const restore = page.match(/onMounted\(async \(\) => \{\s*(try\s*\{[\s\S]*?\}\s*catch\s*\{\})/)?.[1];
const setter = page.match(/const setFiberMode = mode => \{[\s\S]*?\n\};/)?.[0];
assert.ok(initialState && restore && setter, 'read real map initialization, restoration and setter');

function initialize(saved, unavailable = false) {
    const reads = [], writes = [], redraws = [];
    const sandbox = {
        ref: value => ({ value }),
        fiberPreferenceKey: () => 'vizbill:gis:fiber-path:42',
        toggleFiberLines: () => redraws.push(true),
        localStorage: {
            getItem(key) { reads.push(key); if (unavailable) throw new Error('Storage blocked'); return saved; },
            setItem(key, value) { if (unavailable) throw new Error('Storage blocked'); writes.push([key, value]); },
        },
    };
    vm.runInNewContext(`${initialState}\n${restore}\n${setter}\nthis.mode = fiberMode; this.selectMode = setFiberMode;`, sandbox);
    return { ...sandbox, reads, writes, redraws };
}

for (const saved of [null, undefined, '', 'invalid']) test(`default follows roads without a valid preference: ${String(saved)}`, () => {
    const state = initialize(saved);
    assert.equal(state.mode.value, 'road');
    assert.deepEqual(state.reads, ['vizbill:gis:fiber-path:42']);
    assert.equal(state.redraws.length, 0, 'restore before initial map rendering, without a duplicate routing queue');
});
for (const saved of ['straight', 'road']) test(`preserves explicit saved choice: ${saved}`, () => assert.equal(initialize(saved).mode.value, saved));
test('blocked storage still defaults to road and permits manual switching', () => {
    const state = initialize(null, true);
    assert.equal(state.mode.value, 'road');
    state.selectMode('straight');
    assert.equal(state.mode.value, 'straight');
    assert.equal(state.redraws.length, 1);
});
test('manual straight choice persists and is restored on the next visit', () => {
    const state = initialize(null);
    state.selectMode('straight');
    assert.deepEqual(state.writes, [['vizbill:gis:fiber-path:42', 'straight']]);
    assert.equal(initialize(state.writes[0][1]).mode.value, 'straight');
    state.selectMode('invalid');
    state.selectMode('straight');
    assert.equal(state.redraws.length, 1);
});
test('controls default to road and keep both explicit choices available', () => {
    assert.match(controls, /fiberMode:\s*\{\s*type:\s*String,\s*default:\s*'road'/);
    for (const mode of ['straight', 'road']) assert.ok(controls.includes(`$emit('fiber-mode', '${mode}')`));
});
