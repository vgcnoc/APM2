import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { parse, compileTemplate } from '@vue/compiler-sfc';

const source = readFileSync('resources/js/Pages/NetworkData/Partials/OdpNetworkCard.vue', 'utf8');
const { descriptor, errors } = parse(source);

test('ODP card compiles with on-demand port details', () => {
    assert.deepEqual(errors, []);
    assert.deepEqual(compileTemplate({ source: descriptor.template.content, filename: 'OdpNetworkCard.vue', id: 'test' }).errors, []);
    assert.match(source, /const showPortDetails = ref\(false\)/);
    assert.match(source, /<template v-if="showPortDetails">/);
    assert.match(source, /:aria-expanded="showPortDetails"/);
});

test('clicking a socket opens the matching port detail', () => {
    assert.match(source, /@click="scrollToPort\(portNum\)"/);
    assert.match(source, /const scrollToPort = async \(portNum\) => \{[\s\S]*?showPortDetails\.value = true;[\s\S]*?await nextTick\(\);[\s\S]*?odp-\$\{props\.odp\.id\}-port-\$\{portNum\}/);
});
