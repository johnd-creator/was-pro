import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';
import { computed, reactive, ref, unref } from 'vue';
import {
    matchingPlanTypes,
    remainingAfterPlan,
} from '../../resources/js/lib/hauling-plan.ts';
import { calendarDays, statusFor } from '../../resources/js/lib/schedule.ts';

const source = readFileSync(
    new URL(
        '../../resources/js/components/waste-management/PlanCalendar.vue',
        import.meta.url,
    ),
    'utf8',
);
function calendar(width) {
    const script = source
        .split('<script setup lang="ts">')[1]
        .split('</script>')[0];
    const output = ts
        .transpileModule(script, {
            compilerOptions: {
                module: ts.ModuleKind.ESNext,
                target: ts.ScriptTarget.ES2022,
            },
        })
        .outputText.replace(/^import[\s\S]*?from ['"][^'"]+['"];\s*/gm, '')
        .replace(/export \{\};?/g, '');
    const events = [];
    const dependencies = {
        computed,
        reactive,
        ref,
        unref,
        useRemember: (v) => v,
        useOrganizationContext: () => ({ scopedUrl: (v) => v }),
        useForm: (initial) => reactive(initial),
        usePage: () => ({
            url: '/plans',
            props: { auth: { user: { id: 1 } } },
        }),
        defineExpose: ({ select }) => assert.equal(typeof select, 'function'),
        defineEmits:
            () =>
            (...event) =>
                events.push(event),
        window: { innerWidth: width },
        defineProps: () => ({
            canCreate: true,
            scheduleEnabled: true,
            today: '2026-12-18',
            plans: [
                {
                    id: 'a',
                    planned_date: '2026-12-19',
                    status: 'pending_approval',
                },
                {
                    id: 'b',
                    planned_date: '2027-01-07',
                    status: 'pending_approval',
                },
            ],
        }),
        statusFor,
        calendarDays,
        formatLocalDate: (d) =>
            [
                d.getFullYear(),
                String(d.getMonth() + 1).padStart(2, '0'),
                String(d.getDate()).padStart(2, '0'),
            ].join('-'),
    };
    const instance = new Function(
        ...Object.keys(dependencies),
        output + ';return {groups,state,filter,move,select,monthLabel,movable};',
    )(...Object.values(dependencies));
    return { ...instance, events };
}
test('calendar day selection is explicit for occupied and empty dates', () => {
    const c = calendar(1024);
    for (const day of ['2026-12-19', '2026-12-20']) {
        c.select(day);
        assert.equal(c.state.selectedDay, day);
        assert.equal(c.groups.value.length, day.endsWith('19') ? 1 : 0);
        assert.deepEqual(c.events, []);
    }
    c.move(1);
    assert.equal(c.state.selectedDay, '');
    assert.match(source, /:disabled="!state.selectedDay"/);
    assert.match(source, /emit\('add', state.selectedDay\)/);
    c.select('2027-01-07');
    assert.equal(c.state.selectedDay, '2027-01-07');
    assert.equal(c.groups.value[0][0].id, 'b');
});
test('phone agenda changes visible period without defaulting a new plan to the first day', () => {
    const c = calendar(390);
    assert.equal(c.state.view, 'Agenda');
    c.move(1);
    assert.equal(c.state.selectedDay, '');
    assert.match(c.monthLabel.value, /2027/);
    assert.equal(c.groups.value[0][0].id, 'b');
    c.filter.value = 'Menunggu';
    assert.equal(c.groups.value.length, 2);
    assert.match(source, /Semua periode/);
    c.select('2027-01-20');
    assert.equal(c.filter.value, '');
    assert.equal(c.state.selectedDay, '2027-01-20');
});
test('type and batch searches resolve stable ids; remaining capacity is decimal-safe', () => {
    const types = [
        { id: 'a', label: 'Oli A' },
        { id: 'b', label: 'Oli B' },
    ];
    const records = [{ waste_type_id: 'b', record_number: 'Batch-02' }];
    assert.deepEqual(matchingPlanTypes(types, records, ' a '), [
        types[0],
        types[1],
    ]);
    assert.deepEqual(matchingPlanTypes(types, records, ' bATCH-02 '), [
        types[1],
    ]);
    assert.deepEqual(matchingPlanTypes(types, records, 'Oli A'), [types[0]]);
    assert.deepEqual(matchingPlanTypes(types, records, 'unknown'), []);
    assert.equal(remainingAfterPlan(0.3, '0.1'), 0.2);
    assert.equal(remainingAfterPlan(12.35, 12.35), 0);
});

test('calendar changes require the specific schedule permission on the plan', () => {
    const c = calendar(768);
    assert.equal(c.movable({ abilities: { can_realize: true } }), false);
    assert.equal(c.movable({ abilities: { can_approve_schedule: true } }), false);
    assert.equal(c.movable({ abilities: { can_request_schedule: true } }), true);
});
