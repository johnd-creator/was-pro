import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse, compileTemplate } from '@vue/compiler-sfc';
import ts from 'typescript';
import { computed, ref, watch } from 'vue';

const read = (name) =>
    readFileSync(
        new URL('../../resources/js/' + name + '.vue', import.meta.url),
        'utf8',
    );
const main = read('pages/Dashboard');

test('team navigation and package preview expose the right actions', () => {
    const menu = read('components/NavMain');
    const organizations = read('pages/admin/Organizations');
    for (const label of ['Perlu ditinjau', 'Pekerjaan tim']) {
        assert.ok(menu.includes(label) && main.includes(label));
    }
    assert.match(menu, /Catatan saya/);
    assert.match(menu, /Jadwal angkut/);
    assert.match(organizations, /previewStarterPackage/);
    assert.match(read('components/ui/switch/Switch'), /@update:model-value/);
    assert.match(read('pages/waste-management/records/Index'), /hasPermission\('b3_reports.export'\)/);
    for (const kind of ['production', 'utilization']) {
        assert.match(read('pages/waste-management/faba/' + kind + '/Index'), /hasPermission\('faba_reports.export'\)/);
    }
    assert.match(organizations, /installStarterPackage/);
    assert.match(organizations, /install.confirm_code !== org.code/);
});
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
    assert.match(main, /<TaskListPanel\s+v-if="!decisions"\s+section="b3"/);
    assert.match(main, /<TaskListPanel\s+v-if="!decisions"\s+section="faba"/);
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

test('operator home renders Hari ini with direct actions and without management summary', () => {
    const operatorSection = main
        .split('data-testid="operator-home"')[1]
        .split('max-w-[1680px]')[0];
    assert.match(operatorSection, /Hari ini/);
    assert.match(operatorSection, /\+ Catat limbah B3/);
    assert.match(main, /Perlu diperbaiki/);
    assert.match(operatorSection, /workQueue\.counts/);
    assert.match(operatorSection, /Lihat semua/);
    assert.match(operatorSection, /Perbaiki/);
    assert.match(operatorSection, /Jadwal angkut/);
    assert.match(operatorSection, /waste_record:\s*plan\.waste_record_id/);
    assert.match(operatorSection, /waste_hauling_plan_id:\s*plan\.id/);
    assert.match(operatorSection, /Catat realisasi/);
    assert.match(operatorSection, /Input produksi/);
    assert.match(operatorSection, /Pemanfaatan/);
    assert.match(operatorSection, /Tidak ada tugas tertunda\./);
    assert.doesNotMatch(operatorSection, /Ringkasan operasional siap\./);
    assert.doesNotMatch(operatorSection, /dashboard-period/);
    assert.doesNotMatch(operatorSection, /WasteFlowChart|FabaTrendChart/);
});

test('workday reports, handover and readiness compile, and material links retain the balance period',()=>{
 for(const name of ['pages/waste-management/Insights','pages/waste-management/Readiness','components/dashboard/ShiftAction']){
  const result=parse(read(name));
  assert.deepEqual(result.errors,[]);
  assert.deepEqual(compileTemplate({source:result.descriptor.template.content,filename:name+'.vue',id:name}).errors,[]);
 }
 const list=read('pages/waste-management/faba/utilization/Index');
 assert.match(list,/entry\.transaction_date\.startsWith\(period\.value\)/);
 assert.match(list,/props\.initialMaterial/);
 assert.match(faba,/material_type: e\.name/);
 assert.match(main,/plan\.claim\?\.mine/);
});

test('role workstations prioritize actions, preserve review filters and share plan identity', () => {
    assert.ok(main.indexOf('Input produksi FABA') < main.lastIndexOf('data-work-queue'));
    assert.ok(main.indexOf('id="decisions"') < main.indexOf('Belum diambil'));
    assert.match(main, /review_page/);
    assert.match(main, /decisions\.counts\.all/);
    assert.match(main, /Tinjau berikutnya/);
    assert.match(main, /workQueue\.items\.slice\(0, 1\)/);
    for (const view of [main,read('components/waste-management/PlanCalendar'),read('components/waste-management/CreateWasteHaulingForm'),read('components/waste-management/ActionCenter')]) {
        assert.match(view, /<PlanIdentity/);
    }
    const plans = read('pages/waste-management/hauling-plans/Index');
    assert.match(plans, /:can-create="canCreatePlan"/);
    assert.match(plans, /!mixedUnits\.value/);
    assert.match(plans, /<details\s+v-if="selectedWasteTypeId && preferred"/);
    assert.match(read('pages/waste-management/records/Show'),/Belum\s+diajukan/);
});

test('long help is available by pointer, keyboard and touch without submitting forms', () => {
    const source = read('components/waste-management/InfoHint');
    const { descriptor, errors } = parse(source);
    assert.deepEqual(errors, []);
    assert.deepEqual(compileTemplate({source: descriptor.template.content, filename: 'InfoHint.vue', id: 'info-hint'}).errors, []);
    for (const token of ['type="button"', ':aria-describedby="id"', 'role="tooltip"', '@pointerenter', '@focus', '@keydown.esc', '@click.prevent.stop']) {
        assert.ok(source.includes(token), token);
    }
    const review = read('pages/waste-management/records/PendingApproval');
    assert.match(review, /Minimal 10 karakter\.\s*<InfoHint/);
    const plans = read('pages/waste-management/hauling-plans/Index');
    assert.match(plans, /<InfoHint label="filter tanggal masuk"/);
    assert.match(plans, /role="alert"[^>]*>\s*Pilih catatan dengan satuan yang sama/);
});

test('Supervisor puts decisions before reports with keyboard-accessible monthly values', () => {
    const queue = read('components/dashboard/DecisionList');
    const chart = read('components/dashboard/WasteFlowChart');
    assert.ok(main.indexOf('<DecisionList') > 0);
    assert.ok(main.indexOf('<DecisionList') < main.indexOf('data-report'));
    assert.match(queue, /:href="task.href"/);
    assert.match(queue, /scope="row"/);
    assert.match(chart, /<details[^>]*data-monthly/);
    assert.match(chart, /Lihat data per bulan/);
    assert.match(chart, /<caption/);
    for (const source of [queue, chart]) {
        const { descriptor } = parse(source);
        assert.deepEqual(
            compileTemplate({
                source: descriptor.template.content,
                filename: 'view.vue',
                id: 'view',
            }).errors,
            [],
        );
    }
});

test('B3 distinguishes stock from risks and never fills a missing unit with another unit', () => {
    const source = parse(read('components/dashboard/WasteFlowChart')).descriptor
        .scriptSetup.content;
    const script = ts
        .transpileModule(source, {
            compilerOptions: {
                module: ts.ModuleKind.ESNext,
                target: ts.ScriptTarget.ES2022,
            },
        })
        .outputText.replace(/^import[\s\S]*?from ['"][^'"]+['"];\s*/gm, '')
        .replace(/export \{\};?/g, '');
    const data = ref(
        [12, 5, 7, 8, 20, 9].map((qty, i) => ({
            month: i + 7,
            year: 2026,
            unit: 'ton',
            approved_input_quantity: qty,
            hauled_quantity: [3, 4, 8, 10, 9, 6][i],
            closing_backlog_quantity: [9, 10, 9, 7, 18, 21][i],
            expired_backlog_quantity: 0,
            expiring_soon_backlog_quantity: i === 5 ? 2 : 0,
            unit_series:
                i === 5
                    ? {
                          L: {
                              unit: 'L',
                              month: 12,
                              year: 2026,
                              closing_backlog_quantity: 90,
                          },
                      }
                    : {},
        })),
    ).value;
    const deps = {
        computed,
        ref,
        watch,
        defineProps: () => ({ data }),
        dashboardChartPalette: {},
        dashboardChartPreset: {},
    };
    const view = new Function(
        ...Object.keys(deps),
        script +
            ';return {wasteChartOption,totalInput,totalCompleted,latestBacklog,latestSoon,selectedUnit,complete,rows};',
    )(...Object.values(deps));
    assert.deepEqual(
        view.wasteChartOption.value.series.map((series) => series.type),
        ['bar', 'bar', 'line'],
    );
    assert.deepEqual(
        [
            view.totalInput.value,
            view.totalCompleted.value,
            view.latestBacklog.value,
            view.latestSoon.value,
        ],
        [61, 40, 21, 2],
    );
    assert.equal(view.complete.value, true);
    data[0].closing_backlog_quantity = 19;
    data[5].expired_backlog_quantity = 3;
    assert.equal(view.wasteChartOption.value.series[2].data[0], 19);
    assert.equal(view.complete.value, true);
    data[2].hauled_quantity = null;
    assert.equal(view.complete.value, false);
    view.selectedUnit.value = 'L';
    assert.equal(view.complete.value, false);
    assert.deepEqual(
        view.rows.value.map((row) => row.unit),
        ['L'],
    );
});

test('role workstations reuse decision rows and put corrections before hauling shortcuts', () => {
    assert.match(main, /v-if="decisionTable && decisions.items.length"/);
    assert.ok(main.indexOf('data-work-queue') < main.indexOf('>Jadwal angkut ('));
    assert.match(main, /task.reason/);
    assert.match(main, /v-if="!workQueue"/);
    assert.match(main, /v-if="!workQueue.items.length"/);
    const roles = read('pages/admin/Roles');
    assert.match(roles, /<dl\s+class="grid grid-cols-3/);
    assert.match(roles, /roles.length/);
    for(const source of [main,roles]) {
        const {descriptor}=parse(source);
        assert.deepEqual(compileTemplate({source:descriptor.template.content,filename:'role.vue',id:'role'}).errors,[]);
    }
});
