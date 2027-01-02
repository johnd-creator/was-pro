import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';
import { computed, ref, watch, reactive, effectScope, nextTick } from 'vue';
import {
    actualQuantityLimit,
    availablePlanRecords,
    availablePlanWasteTypes,
    planRecordsForType,
    planRecordsForPeriod,
    planRecordsForDateRange,
    planQuantityError,
    initialActualDate,
    haulingActualStatus,
    haulingPlanStatus,
} from '../../resources/js/lib/hauling-plan.ts';

test('plan and realization approval are explicitly distinct', () => {
    assert.equal(haulingPlanStatus('approved'), 'Rencana disetujui');
    assert.equal(haulingActualStatus('approved'), 'Realisasi disetujui');
    assert.equal(
        haulingPlanStatus('pending_approval'),
        'Menunggu persetujuan rencana',
    );
});
test('actual quantity limit uses linked remaining budget and exact record availability', () => {
    const record = { remaining_quantity: 100, available_quantity: 25 };
    assert.equal(actualQuantityLimit(record), 25);
    assert.equal(
        actualQuantityLimit(record, { remaining_plan_quantity: 12.34 }),
        12.34,
    );
    assert.equal(
        actualQuantityLimit(record, { remaining_plan_quantity: 0 }),
        0,
    );
    assert.equal(actualQuantityLimit({ remaining_quantity: 10 }), 10);
    assert.equal(actualQuantityLimit({ remaining_quantity: -1 }), 0);
});

test('linked dates respect explicit server reference without shifting unlinked local dates', () => {
    assert.equal(
        initialActualDate('2026-11-12', 'plan-id', '2026-11-11'),
        '2026-11-11',
    );
    assert.equal(
        initialActualDate('2026-11-10', 'plan-id', '2026-11-11'),
        '2026-11-11',
    );
    assert.equal(
        initialActualDate('2026-11-12', '', '2026-11-11'),
        '2026-11-12',
    );
    assert.equal(initialActualDate('2026-11-12', 'plan-id'), '');
});

test('linked defaults use the server business day across year boundaries', () => {
    assert.equal(
        initialActualDate('2026-12-31', 'plan-id', '2027-01-01'),
        '2027-01-01',
    );
    assert.equal(
        initialActualDate('2027-01-01', 'plan-id', '2026-12-31'),
        '2026-12-31',
    );
    assert.equal(
        initialActualDate('2027-01-01', 'plan-id', '2027-01-01'),
        '2027-01-01',
    );
});

test('unlinked legacy defaults preserve the browser day with or without a server limit', () => {
    assert.equal(
        initialActualDate('2026-12-31', null, '2027-01-01'),
        '2026-12-31',
    );
    assert.equal(
        initialActualDate('2027-01-01', undefined, '2026-12-31'),
        '2027-01-01',
    );
    assert.equal(initialActualDate('2026-11-10'), '2026-11-10');
});

test('linked defaults stay blank when the server business day is unavailable', () => {
    assert.equal(initialActualDate('2026-11-10', 'plan-id'), '');
    assert.equal(initialActualDate('2026-11-10', 'plan-id', ''), '');
});

test('hauling list uses readable bullet separators in source labels', () => {
    const source = readFileSync(
        new URL(
            '../../resources/js/pages/waste-management/haulings/Index.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(source, /\u2022 \{\{ record\.source \}\}/);
    assert.doesNotMatch(source, /[\u00c2\u00c3\ufffd]/);
});

test('plan selector excludes exhausted allocations and keeps eligible records unchanged', () => {
    const records = [
        { id: 'exhausted', available_quantity: 0 },
        { id: 'reserved', available_quantity: -1 },
        { id: 'eligible', available_quantity: 0.01 },
        { id: 'available', available_quantity: 10 },
    ];
    assert.deepEqual(availablePlanRecords(records), records.slice(2));
    assert.equal(records.length, 4);
    assert.deepEqual(availablePlanRecords(records.slice(0, 2)), []);
    assert.deepEqual(availablePlanRecords([]), []);
    assert.equal(
        availablePlanRecords(records).find(
            (record) => record.id === 'exhausted',
        ),
        undefined,
    );
});

test('plan options, preselection, selected record and empty state share eligible collection', () => {
    const source = readFileSync(
        new URL(
            '../../resources/js/pages/waste-management/hauling-plans/Index.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(source, /availablePlanRecords\(props.records\)/);
    assert.match(source, /selectableRecords.value.find/);
    assert.match(source, /preselectedRecord\?\.waste_type_id/);
    assert.match(source, /preselectedRecord\.id/);
    assert.match(source, /filteredRecords.value.find/);
    assert.match(source, /v-for="record in filteredRecords"/);
    assert.match(source, /v-model="selectedWasteTypeId"/);
    assert.match(source, /watch\(\s*selectedWasteTypeId/);
    assert.match(source, /form\.items = \[\]/);
    assert.match(source, /v-if="!selectableRecords.length"/);
    assert.match(source, /tersedia untuk alokasi baru/);
});

test('type options use stable IDs and only eligible records, preserving same-name types', () => {
    const records = [
        {
            id: 'one',
            waste_type_id: 'type-a',
            available_quantity: 3,
            waste_type: { name: 'Oli', code: 'A' },
        },
        {
            id: 'two',
            waste_type_id: 'type-a',
            available_quantity: 4,
            waste_type: { name: 'Oli', code: 'A' },
        },
        {
            id: 'three',
            waste_type_id: 'type-b',
            available_quantity: 5,
            waste_type: { name: 'Oli', code: 'B' },
        },
        {
            id: 'four',
            waste_type_id: 'type-c',
            available_quantity: 0,
            waste_type: { name: 'Kosong', code: null },
        },
        {
            id: 'five',
            waste_type_id: 'type-d',
            available_quantity: -1,
            waste_type: null,
        },
    ];
    assert.deepEqual(availablePlanWasteTypes(records), [
        { id: 'type-a', label: 'Oli \u2022 A' },
        { id: 'type-b', label: 'Oli \u2022 B' },
    ]);
    assert.deepEqual(
        planRecordsForType(records, 'type-a'),
        records.slice(0, 2),
    );
    assert.deepEqual(planRecordsForType(records, 'type-b'), [records[2]]);
    assert.deepEqual(planRecordsForType(records, 'type-c'), []);
    assert.deepEqual(planRecordsForType(records, ''), []);
    assert.deepEqual(planRecordsForType(records, 'unknown'), []);
    assert.deepEqual(availablePlanWasteTypes([]), []);
    assert.equal(records.length, 5);
});

test('missing waste type labels fall back to the stable identifier without hiding available batches', () => {
    const records = [
        {
            id: 'one',
            waste_type_id: 'type-a',
            available_quantity: 3,
            waste_type: null,
        },
    ];
    assert.deepEqual(availablePlanWasteTypes(records), [
        { id: 'type-a', label: 'type-a' },
    ]);
    assert.deepEqual(planRecordsForType(records, 'type-a'), records);
});

function mountPicker(records, query = '', plans = []) {
    const source = readFileSync(
        new URL(
            '../../resources/js/pages/waste-management/hauling-plans/Index.vue',
            import.meta.url,
        ),
        'utf8',
    );
    const script = source
        .split('<script setup lang="ts">')[1]
        .split('</script>')[0];
    const compiled = ts
        .transpileModule(script, {
            compilerOptions: {
                module: ts.ModuleKind.ESNext,
                target: ts.ScriptTarget.ES2022,
            },
        })
        .outputText.replace(/^import[\s\S]*?from ['"][^'"]+['"];\s*/gm, '')
        .replace(/export \{\};?/g, '');
    const submissions = [];
    const confirmations = [];
    let accept = false;
    const dependencies = {
        window: {
            confirm(message) {
                confirmations.push(message);
                return accept;
            },
        },

        onMounted: (run) => run(),
        defineProps: () => ({ records, plans, plansEnabled: true }),
        usePage: () => ({ url: '/hauling-plans' + query, props: {} }),
        useForm: (initial) =>
            reactive({
                ...initial,
                processing: false,
                errors: {},
                clearErrors() {
                    this.errors = {};
                },
                post(url, options) {
                    submissions.push({
                        items: this.items.map((item) => ({ ...item })),
                        url,
                        options,
                    });
                },
            }),
        useOrganizationContext: () => ({ scopedUrl: (url) => url }),
        usePermissions: () => ({ hasPermission: () => true }),
        formatLocalDate: () => '2026-11-12',
        store: { url: () => '/hauling-plans' },
        computed,
        ref,
        watch,
        availablePlanRecords,
        availablePlanWasteTypes,
        planRecordsForType,
        planRecordsForDateRange,
        planQuantityError,
    };
    const scope = effectScope();
    const state = scope.run(() =>
        new Function(
            ...Object.keys(dependencies),
            compiled +
                ';return { visiblePlans, showingHistory, form, startDate, endDate, selectedWasteTypeId, filteredRecords, selectedItems, canSubmit, submit, toggleRecord, guardTypeChange, pendingStart, pendingEnd, applyDateRange, review, reviewing };',
        )(...Object.values(dependencies)),
    );
    return {
        ...state,
        submissions,
        confirmations,
        allowChange: () => {
            accept = true;
        },
        stop: () => scope.stop(),
    };
}

test('changing waste type asks before removing quantities and review does not submit', () => {
    const picker = mountPicker(
        [
            {
                id: 'one',
                waste_type_id: 'a',
                available_quantity: 4,
                unit: 'kg',
                waste_type: null,
            },
        ],
        '?waste_record=one',
    );
    try {
        picker.form.items[0].quantity = 2;
        const event = new Event('click', { cancelable: true });
        picker.guardTypeChange(event, 'b');
        assert.equal(event.defaultPrevented, true);
        assert.equal(picker.form.items[0].quantity, 2);
        picker.review(true);
        assert.equal(picker.reviewing.value, true);
        assert.equal(picker.submissions.length, 0);
        picker.review(false);
        assert.equal(picker.form.items[0].quantity, 2);
        picker.allowChange();
        const next = new Event('click', { cancelable: true });
        picker.guardTypeChange(next, 'b');
        assert.equal(next.defaultPrevented, false);
        picker.selectedWasteTypeId.value = 'b';
        assert.deepEqual(picker.form.items, []);
    } finally {
        picker.stop();
    }
});

test('multi picker preserves deep links, explicit quantities and clears stale selections on type change', () => {
    const records = [
        {
            id: 'one',
            waste_type_id: 'a',
            available_quantity: 3,
            waste_type: null,
        },
        {
            id: 'two',
            waste_type_id: 'b',
            available_quantity: 4,
            waste_type: null,
        },
        {
            id: 'three',
            waste_type_id: 'b',
            available_quantity: 5,
            waste_type: null,
        },
    ];
    const picker = mountPicker(records, '?waste_record=one');
    try {
        assert.equal(picker.selectedWasteTypeId.value, 'a');
        assert.deepEqual(picker.form.items, [
            { waste_record_id: 'one', quantity: '' },
        ]);
        picker.form.items[0].quantity = 2;
        picker.selectedWasteTypeId.value = 'b';
        assert.deepEqual(picker.form.items, []);
        picker.toggleRecord('two');
        picker.form.items[0].quantity = 4;
        picker.toggleRecord('three');
        assert.deepEqual(picker.form.items, [
            { waste_record_id: 'two', quantity: 4 },
            { waste_record_id: 'three', quantity: '' },
        ]);
        picker.toggleRecord('one');
        assert.equal(picker.form.items.length, 2);
        picker.toggleRecord('two');
        assert.deepEqual(picker.form.items, [
            { waste_record_id: 'three', quantity: '' },
        ]);
        picker.toggleRecord('two');
        assert.equal(picker.form.items[1].quantity, '');
    } finally {
        picker.stop();
    }
});

test('multi picker rejects unavailable deep links and cannot select exhausted or unknown batches', () => {
    const records = [
        {
            id: 'empty',
            waste_type_id: 'a',
            available_quantity: 0,
            waste_type: null,
        },
    ];
    for (const query of [
        '',
        '?waste_record=empty',
        '?waste_record=not-authorized',
    ]) {
        const picker = mountPicker(records, query);
        try {
            assert.equal(picker.selectedWasteTypeId.value, '');
            assert.deepEqual(picker.form.items, []);
            picker.toggleRecord('empty');
            picker.toggleRecord('not-authorized');
            assert.deepEqual(picker.form.items, []);
            assert.equal(picker.canSubmit.value, false);
        } finally {
            picker.stop();
        }
    }
});

test('plan quantity validation rejects invalid or over-allocated quantities and preserves valid full balances', () => {
    const record = { available_quantity: 2457, unit: 'kg' };
    for (const value of [
        '',
        ' ',
        0,
        -1,
        '1.001',
        'NaN',
        Infinity,
        '1e3',
        '2,457',
        '10000000000',
        2457.01,
    ]) {
        assert.notEqual(planQuantityError(value, record), '', String(value));
    }
    for (const value of [0.01, '0.10', 2457, '2457.00', '100.23']) {
        assert.equal(planQuantityError(value, record), '', String(value));
    }
    assert.match(planQuantityError(2457.01, record), /2.457 kg/);
    assert.notEqual(
        planQuantityError(0.01, { available_quantity: 0, unit: 'ton' }),
        '',
    );
    assert.notEqual(
        planQuantityError(1, { available_quantity: NaN, unit: 'kg' }),
        '',
    );
    assert.notEqual(planQuantityError(1), '');
    assert.equal(
        planQuantityError('0.29', { available_quantity: 0.29, unit: 'ton' }),
        '',
    );
    assert.notEqual(
        planQuantityError('0.30', { available_quantity: 0.29, unit: 'ton' }),
        '',
    );
});

test('multi submit validates every item and rechecks changed availability with no automatic allocation', () => {
    const records = reactive([
        {
            id: 'one',
            waste_type_id: 'a',
            available_quantity: 20,
            unit: 'kg',
            waste_type: null,
        },
        {
            id: 'two',
            waste_type_id: 'a',
            available_quantity: 5,
            unit: 'kg',
            waste_type: null,
        },
    ]);
    const picker = mountPicker(records, '?waste_record=one');
    try {
        for (const value of ['', 0, -2, '0.001', 20.01]) {
            picker.form.items[0].quantity = value;
            assert.equal(picker.canSubmit.value, false);
            picker.submit();
        }
        assert.equal(picker.submissions.length, 0);
        picker.form.items[0].quantity = 20;
        picker.toggleRecord('two');
        assert.equal(picker.canSubmit.value, false);
        picker.form.items[1].quantity = 5.01;
        assert.equal(picker.canSubmit.value, false);
        picker.form.items[1].quantity = 5;
        assert.equal(picker.canSubmit.value, true);
        picker.submit();
        assert.equal(picker.submissions.length, 1);
        assert.deepEqual(picker.submissions[0].items, [
            { waste_record_id: 'one', quantity: 20 },
            { waste_record_id: 'two', quantity: 5 },
        ]);
        picker.form.processing = true;
        picker.toggleRecord('one');
        picker.submit();
        assert.equal(picker.form.items.length, 2);
        assert.equal(picker.submissions.length, 1);
        picker.form.processing = false;
        records[1].available_quantity = 4;
        assert.equal(picker.canSubmit.value, false);
        picker.submit();
        assert.equal(picker.submissions.length, 1);
        picker.form.items[1].quantity = 4;
        picker.form.planned_date = '';
        assert.equal(picker.canSubmit.value, false);
        picker.form.planned_date = '2026-11-12';
        picker.form.items.push({ waste_record_id: 'one', quantity: 1 });
        assert.equal(picker.canSubmit.value, false);
    } finally {
        picker.stop();
    }
});

test('multi picker caps selection and clears the draft after successful submission', () => {
    const records = Array.from({ length: 51 }, (_, index) => ({
        id: String(index),
        waste_type_id: 'a',
        available_quantity: 2,
        unit: 'kg',
        waste_type: null,
    }));
    const picker = mountPicker(records);
    try {
        picker.selectedWasteTypeId.value = 'a';
        for (const record of records) picker.toggleRecord(record.id);
        assert.equal(picker.form.items.length, 50);
        picker.form.items.forEach((item) => (item.quantity = 1));
        picker.submit();
        assert.equal(picker.submissions.length, 1);
        picker.submissions[0].options.onSuccess();
        assert.deepEqual(picker.form.items, []);
        assert.equal(picker.canSubmit.value, false);
    } finally {
        picker.stop();
    }
});

test('incoming month filters hauling records without losing year or availability context', () => {
    const records = [
        { date: '2025-11-02', available_quantity: 5, waste_type_id: 'a' },
        { date: '2026-11-02', available_quantity: 8, waste_type_id: 'b' },
        { date: '2026-11-03', available_quantity: 0, waste_type_id: 'a' },
        { date: null, available_quantity: 2, waste_type_id: 'c' },
    ];
    assert.equal(planRecordsForPeriod(records, '').length, 4);
    const period = planRecordsForPeriod(records, '2026-11');
    assert.equal(period.length, 2);
    assert.deepEqual(planRecordsForType(period, 'b'), [records[1]]);
    assert.deepEqual(planRecordsForType(period, 'a'), []);
});

test('date range filters inclusively and permits open bounds without mixing unrecorded dates', () => {
    const records = [
        { date: '2026-01-01' },
        { date: '2026-02-05' },
        { date: '2026-03-31' },
        { date: null },
    ];
    assert.deepEqual(planRecordsForDateRange(records, '', ''), records);
    assert.deepEqual(
        planRecordsForDateRange(records, '2026-02-05', '2026-03-31'),
        records.slice(1, 3),
    );
    assert.deepEqual(
        planRecordsForDateRange(records, '', '2026-01-01'),
        records.slice(0, 1),
    );
    assert.deepEqual(
        planRecordsForDateRange(records, '2026-03-31', ''),
        records.slice(2, 3),
    );
    assert.deepEqual(
        planRecordsForDateRange(records, '2026-04-01', '2026-01-01'),
        [],
    );
});

test('range changes keep matching batches, confirm losses and allow cancellation without changing quantities', async () => {
    const records = [
        {
            id: 'one',
            waste_type_id: 'a',
            date: '2026-02-05',
            available_quantity: 10,
            waste_type: null,
        },
        {
            id: 'two',
            waste_type_id: 'a',
            date: '2026-03-01',
            available_quantity: 10,
            waste_type: null,
        },
    ];
    const picker = mountPicker(records, '?waste_record=one');
    try {
        picker.form.items[0].quantity = 5;
        picker.toggleRecord('two');
        picker.form.items[1].quantity = 3;
        picker.pendingStart.value = '2026-02-05';
        assert.equal(picker.canSubmit.value, false);
        picker.applyDateRange();
        assert.deepEqual(
            picker.form.items.map((item) => item.quantity),
            [5, 3],
        );
        assert.equal(picker.confirmations.length, 0);
        picker.pendingStart.value = '2026-03-01';
        picker.applyDateRange();
        await nextTick();
        assert.equal(picker.confirmations.length, 1);
        assert.equal(picker.startDate.value, '2026-02-05');
        assert.equal(picker.pendingStart.value, '2026-02-05');
        assert.deepEqual(
            picker.form.items.map((item) => item.quantity),
            [5, 3],
        );
        picker.allowChange();
        picker.pendingStart.value = '2026-03-01';
        picker.applyDateRange();
        assert.equal(picker.selectedWasteTypeId.value, 'a');
        assert.deepEqual(picker.filteredRecords.value, [records[1]]);
        assert.deepEqual(picker.form.items, [
            { waste_record_id: 'two', quantity: 3 },
        ]);
        assert.equal(picker.canSubmit.value, true);
        picker.pendingEnd.value = '2025-12-01';
        picker.applyDateRange();
        assert.equal(picker.endDate.value, '');
        assert.equal(picker.canSubmit.value, false);
        picker.pendingEnd.value = '2026-03-01';
        picker.pendingStart.value = '2026-01-01';
        picker.applyDateRange();
        picker.toggleRecord('one');
        assert.equal(picker.form.items[1].quantity, '');
    } finally {
        picker.stop();
    }
});

test('hauling detail timeline uses an encoding-safe separator without mojibake', () => {
    const source = readFileSync(
        new URL(
            '../../resources/js/pages/waste-management/haulings/Show.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        source,
        /\{\{\s*displayDay\(history\.hauling_date\)\s*\}\}\s*&bull;\s*\{\{\s*displayQuantity\(\s*history\.quantity,\s*history\.unit,?\s*\)\s*\}\}/,
    );
    assert.doesNotMatch(source, /[\u00c2\u00c3\ufffd]/);
});

test('record list and detail route through server-selected plan or legacy actual action', () => {
    for (const name of ['Index', 'Show']) {
        const source = readFileSync(
            new URL(
                `../../resources/js/pages/waste-management/records/${name}.vue`,
                import.meta.url,
            ),
            'utf8',
        );
        assert.match(source, /hauling_action/);
        assert.match(
            source,
            /hauling_action\s*===\s*'plan'[\s\S]*?wasteManagementRoutes\s*\.haulingPlans\s*\.index[\s\S]*?wasteManagementRoutes\s*\.haulings\.create/,
        );
        assert.doesNotMatch(source, /Ajukan angkut|Ajukan pengangkutan limbah/);
    }
});

test('empty plan choices explain date filters and ownership without granting access', () => {
    const source = readFileSync(
        new URL(
            '../../resources/js/pages/waste-management/hauling-plans/Index.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(source, /form\.processing \|\| !wasteTypes\.length/);
    assert.match(
        source.replace(/\s+/g, ' '),
        /!invalidDateRange && !periodRecords\.length/,
    );
    assert.match(source, /Kosongkan atau ubah rentang tanggal/);
    assert.match(source, /Pengajuan memakai catatan Anda/);
    assert.match(source, /jadwal\s+yang disetujui untuk\s+realisasi/);
});

test('multi batch retries retain the key only for the identical outgoing payload', () => {
    const records = [
        {
            id: 'one',
            waste_type_id: 'a',
            available_quantity: 20,
            unit: 'kg',
            waste_type: null,
        },
        {
            id: 'two',
            waste_type_id: 'a',
            available_quantity: 5,
            unit: 'kg',
            waste_type: null,
        },
    ];
    const picker = mountPicker(records, '?waste_record=one');
    const lastKey = () =>
        picker.submissions.at(-1).options.headers['Idempotency-Key'];
    try {
        picker.form.items[0].quantity = 1;
        picker.submit();
        const original = lastKey();
        picker.submit();
        assert.equal(lastKey(), original);
        for (const edit of [
            () => (picker.form.items[0].quantity = 2),
            () => (picker.form.planned_date = '2026-11-20'),
            () => (picker.form.notes = 'Updated load'),
            () => {
                picker.toggleRecord('two');
                picker.form.items[1].quantity = 1;
            },
        ]) {
            const before = lastKey();
            edit();
            picker.submit();
            assert.notEqual(lastKey(), before);
            const retryKey = lastKey();
            picker.submit();
            assert.equal(lastKey(), retryKey);
        }
        const failedKey = lastKey();
        picker.submissions.at(-1).options.onError();
        picker.submit();
        assert.notEqual(lastKey(), failedKey);
    } finally {
        picker.stop();
    }
});

test('plan table shows only pending plans and reacts to approval and rejection without deleting history', () => {
    const plans = reactive([
        { id: 'pending', status: 'pending_approval' },
        { id: 'approved', status: 'approved' },
        { id: 'rejected', status: 'rejected' },
        { id: 'closed', status: 'closed' },
    ]);
    const pending = mountPicker([], '', plans);
    const history = mountPicker([], '?view=history', plans);
    assert.deepEqual(
        pending.visiblePlans.value.map((p) => p.id),
        ['pending'],
    );
    assert.deepEqual(
        history.visiblePlans.value.map((p) => p.id),
        ['approved', 'rejected', 'closed'],
    );
    plans[0].status = 'approved';
    assert.equal(pending.visiblePlans.value.length, 0);
    assert.equal(history.visiblePlans.value.length, 4);
    plans[0].status = 'pending_approval';
    assert.equal(pending.visiblePlans.value.length, 1);
    plans[0].status = 'rejected';
    assert.equal(pending.visiblePlans.value.length, 0);
    assert.equal(plans.length, 4);
    pending.stop();
    history.stop();
});

test('plan list has semantic scrollable table and separate history with authorized detail links', () => {
    const source = readFileSync(
        new URL(
            '../../resources/js/pages/waste-management/hauling-plans/Index.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(source, /<table/);
    assert.match(source, /scope="col"/);
    assert.match(source, /overflow-x-auto/);
    assert.match(source, /tabindex="0"/);
    assert.match(source, /v-for="plan in visiblePlans"/);
    assert.match(source, /view: 'history'/);
    assert.match(source, /:href="show.url\(plan.id\)"/);
    assert.match(source, /Tidak ada rencana yang menunggu persetujuan/);
});
