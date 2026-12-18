import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse, compileTemplate } from '@vue/compiler-sfc';
import ts from 'typescript';

const read = (name) =>
    readFileSync(
        new URL('../../resources/js/' + name + '.vue', import.meta.url),
        'utf8',
    );
const main = read('pages/Dashboard');
const faba = read('pages/waste-management/faba/Dashboard');
const reports = read('pages/waste-management/faba/reports/Index');
function logic(source, name, bindings) {
    const text = source.match(
        new RegExp('function ' + name + '\\([\\s\\S]+?\\n\\}'),
    )[0];
    const compiled = ts.transpileModule(text, {
        compilerOptions: { target: ts.ScriptTarget.ES2022 },
    }).outputText;
    return Function(
        ...Object.keys(bindings),
        compiled + ';return ' + name,
    )(...Object.values(bindings));
}
test('dashboard tasks follow the workspace and critical B3 records retain an action', () => {
    assert.match(main, /<TaskListPanel\s+section="b3"/);
    assert.match(main, /<TaskListPanel\s+section="faba"/);
    assert.match(main, /criticalActionHref\s*\?\?\s*notificationHref/);
    assert.match(main, /Tinjau catatan kritis/);
    const panel = read('components/dashboard/TaskListPanel');
    assert.match(panel, /queue\.visible\s*&&/);
    assert.match(panel, /props\.section === 'faba'|props\.section==='faba'/);
    for (const source of [
        main,
        faba,
        reports,
        panel,
        read('components/waste-management/FabaDashboardLink'),
        read('components/waste-management/FabaExportScope'),
    ]) {
        const result = parse(source);
        assert.deepEqual(result.errors, []);
        assert.deepEqual(
            compileTemplate({
                source: result.descriptor.template.content,
                filename: 'Dashboard.vue',
                id: 'dashboard',
            }).errors,
            [],
        );
    }
});
test('monthly charts retain material and year and never offer inaccessible recap destinations', () => {
    const canViewRecaps = { value: false };
    const material = { value: 'all' };
    const period = logic(faba, 'periodDestination', {
        canViewRecaps,
        material,
        props: { year: 2025 },
        wasteManagementRoutes: {
            faba: {
                recaps: {
                    monthly: { url: ({ query }) => ['month', query] },
                    stockCard: { url: ({ query }) => ['stock', query] },
                },
            },
        },
    });
    assert.equal(period(2), undefined);
    canViewRecaps.value = true;
    assert.deepEqual(period(2), ['month', { year: 2025, month: 2 }]);
    material.value = 'bottom_ash';
    assert.deepEqual(period(2), [
        'stock',
        { year: 2025, month: 2, material_type: 'bottom_ash' },
    ]);
    const item = logic(faba, 'transactionDestination', {
        hasPermission: () => false,
    });
    for (const movement_type of [
        'production',
        'utilization_internal',
        'adjustment_in',
    ]) {
        assert.equal(item({ movement_type }), undefined);
    }
});
test('dirty and loading reports prevent stale exports across all formats', () => {
    const calls = [];
    const exportBlocked = { value: true };
    const download = logic(reports, 'download', {
        exportBlocked,
        scopedUrl: (url) => url + '?org=one',
        window: { location: { assign: (url) => calls.push(url) } },
    });
    download('xlsx');
    assert.deepEqual(calls, []);
    exportBlocked.value = false;
    download('pdf');
    assert.deepEqual(calls, ['pdf?org=one']);
    assert.match(reports, /filtersChanged\.value\s*\|\|\s*applying\.value/);
    assert.equal((reports.match(/<FabaExportScope/g) ?? []).length, 8);
    assert.equal(
        (reports.match(/:disabled="exportBlocked"/g) ?? []).length,
        16,
    );
});
test('FABA creation responds to form width and blocks submission while location is unresolved', () => {
    for (const name of ['utilization', 'production']) {
        const form = read('pages/waste-management/faba/' + name + '/Create');
        assert.match(form, /@container\/faba/);
        assert.match(form, /@4xl\/faba:grid-cols-/);
        assert.match(form, /@blocked="geoBlocked = \$event"/);
        assert.match(form, /:blocked="geoBlocked"/);
        logic(form, 'submit', { geoBlocked: { value: true } })();
    }
});
