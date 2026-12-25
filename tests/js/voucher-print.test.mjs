import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { filteredVoucherPrintParams } from '../../resources/js/Utils/voucher-print.mjs';

test('bulk print includes all applied filters and omits pagination, selection and tenant overrides', () => {
    const filters = { category: 'reseller', search: 'BATCH & 1', status: 'available', profile_id: 4,
        reseller_id: 15, area_id: 2, start_date: '2026-12-01', end_date: '2026-12-25',
        page: 3, vouchers_page: 4, ids: [1, 2], customer_ids: [9], company_id: 77, scope: 'anything' };
    const params = filteredVoucherPrintParams(filters);
    assert.deepEqual(Object.fromEntries(params), { scope: 'filtered', category: 'reseller', search: 'BATCH & 1',
        status: 'available', profile_id: '4', reseller_id: '15', area_id: '2', start_date: '2026-12-01', end_date: '2026-12-25' });
    assert.equal(new URLSearchParams(params.toString()).get('search'), 'BATCH & 1');
    assert.equal(filters.scope, 'anything');
});

test('empty filters still explicitly request filtered printing, never an empty ids selection', () => {
    for (const filters of [undefined, null, {}, { search: '', status: null, ids: [1], area_id: undefined }]) {
        assert.equal(filteredVoucherPrintParams(filters).toString(), 'scope=filtered');
    }
    assert.equal(filteredVoucherPrintParams({ reseller_id: 'system' }).get('reseller_id'), 'system');
    assert.equal(filteredVoucherPrintParams({ search: ['bad'], status: {}, category: false }).size, 1);
});

test('voucher UI keeps separate page, selected and all-results actions and uses applied filters', () => {
    const source = readFileSync(new URL('../../resources/js/Pages/Vouchers/Index.vue', import.meta.url), 'utf8');
    assert.match(source, /@click="printSelected"/);
    assert.match(source, /@click="printVisible"/);
    assert.match(source, /@click="printAllFiltered"/);
    assert.match(source, /filteredVoucherPrintParams\(props\.filters\)/);
    assert.match(source, /Number\(props\.vouchers\.total\) > props\.filteredPrintLimit/);
});
