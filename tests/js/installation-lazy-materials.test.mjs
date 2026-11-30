import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';

const source = readFileSync('resources/js/Pages/Customers/Installed.vue', 'utf8');
const { descriptor, errors } = parse(source);

test('installation page compiles with material loading and retry feedback', () => {
    assert.deepEqual(errors, []);
    assert.doesNotThrow(() => compileScript(descriptor, { id: 'installed' }));
    assert.deepEqual(compileTemplate({ source: descriptor.template.content, filename: 'Installed.vue', id: 'installed' }).errors, []);
    assert.match(source, /only:\s*\['materials', 'materialTransactions'\]/);
    assert.match(source, /await nextTick\(\);\s*openAssignModalWithMaterials\(customer\)/);
    assert.match(source, /if \(!loaded\) materialLoadError\.value = true/);
    assert.match(source, /@click="openAssignModal\(materialLoadCustomer\)"/);
});

test('server material data is optional on first load', () => {
    const controller = readFileSync('app/Http/Controllers/CustomerController.php', 'utf8');
    assert.match(controller, /'materials'\s*=>\s*Inertia::lazy\(fn\s*\(\)\s*=>\s*\\App\\Models\\Material::with\('stocks'\)/);
    assert.match(controller, /'materialTransactions'\s*=>\s*Inertia::lazy\(fn\s*\(\)\s*=>\s*\\App\\Models\\MaterialTransaction::where\('type',\s*'in'\)/);
});
