import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { parse, compileTemplate } from '@vue/compiler-sfc';
import { paginateAttendanceRanking } from '../../resources/js/Components/Attendance/attendanceRankingPagination.js';

test('ranking is paginated in order, ten rows at a time', () => {
    const list = Array.from({ length: 23 }, (_, i) => i + 1);
    assert.deepEqual(paginateAttendanceRanking(list, 1), { items: list.slice(0, 10), totalPages: 3, offset: 0 });
    assert.deepEqual(paginateAttendanceRanking(list, 2), { items: list.slice(10, 20), totalPages: 3, offset: 10 });
    assert.deepEqual(paginateAttendanceRanking(list, 3), { items: list.slice(20), totalPages: 3, offset: 20 });
});

test('empty and out-of-range pages are safe', () => {
    assert.deepEqual(paginateAttendanceRanking([], 5), { items: [], totalPages: 1, offset: 0 });
    assert.deepEqual(paginateAttendanceRanking([1], 9), { items: [1], totalPages: 1, offset: 0 });
});

test('ranking widget compiles and resets page when filters change', () => {
    const { descriptor, errors } = parse(readFileSync('resources/js/Components/Attendance/DashboardWorstAttendanceWidget.vue', 'utf8'));
    assert.deepEqual(errors, []);
    assert.deepEqual(compileTemplate({ source: descriptor.template.content, filename: 'DashboardWorstAttendanceWidget.vue', id: 'test' }).errors, []);
    assert.match(descriptor.scriptSetup.content, /watch\(\[currentMonthValue, \(\) => props\.selectedAreaId\]/);
    assert.match(descriptor.template.content, /rankOffset \+ idx \+ 1/);
});
