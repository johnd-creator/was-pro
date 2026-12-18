import assert from 'node:assert/strict';
import test from 'node:test';
import { activityTime, adminChanges } from '../../resources/js/lib/activity.ts';

test('audit timestamps in UTC match the timeline and preserve explicit offsets', () => {
    assert.equal(
        activityTime('2026-12-18 10:51:00'),
        activityTime('2026-12-18T17:51:00+07:00'),
    );
    assert.equal(
        activityTime('2026-12-18 10:51:00.000'),
        activityTime('2026-12-18T10:51:00Z'),
    );
    assert.equal(activityTime('invalid'), '—');
});
import { currentLocationIds } from '../../resources/js/lib/geo.ts';
import {
    destinations,
    ratio,
} from '../../resources/js/lib/operations-metrics.ts';
import {
    calendarDays,
    statusFor,
    totals,
} from '../../resources/js/lib/schedule.ts';

test('calendar aligns Mondays and handles leap years and cross-year weeks', () => {
    const days = calendarDays('2024-02-28', false);
    assert.equal(days[0].getDay(), 1);
    assert.ok(days.some((d) => d.getMonth() === 1 && d.getDate() === 29));
    const week = calendarDays('2026-01-01', true);
    assert.equal(week.length, 7);
    assert.equal(week[0].getFullYear(), 2025);
});
test('pending actual is not complete and totals respect units', () => {
    const p = {
        status: 'approved',
        planned_date: '2026-01-01',
        remaining_plan_quantity: 0,
        quantity: 20,
        approved_actual_quantity: 10,
        pending_actual_quantity: 10,
    };
    assert.equal(statusFor(p, '2026-01-02'), 'Realisasi ditinjau');
    assert.equal(
        statusFor(
            { ...p, remaining_plan_quantity: 10, pending_actual_quantity: 0 },
            '2026-01-02',
        ),
        'Melewati jadwal',
    );
    assert.equal(
        totals([
            { unit: 'kg', quantity: 1.05 },
            { unit: 'kg', quantity: 0.95 },
            { unit: 'liter', quantity: 3 },
        ]),
        '2 kg · 3 liter',
    );
});
test('utilization can exceed production without dividing by zero', () => {
    assert.equal(ratio(2, 0), '—');
    assert.equal(ratio(3, 2), '150%');
    const rows = [
        { material: 'fly_ash', name: 'A', volume: 2 },
        { material: 'bottom_ash', name: 'A', volume: 4 },
    ];
    assert.deepEqual(destinations(rows, 'all'), [['A', 6]]);
    assert.deepEqual(destinations(rows, 'fly_ash'), [['A', 2]]);
});

test('admin history displays meaningful permission changes and role names', () => {
    assert.deepEqual(
        adminChanges(
            { ditambahkan: ['waste_hauling.approve'], dicabut: [] },
            [],
            [],
        ),
        ['Izin ditambahkan · Menyetujui pengangkutan limbah'],
    );
    assert.deepEqual(
        adminChanges(
            {
                sebelum: { role_id: 'old', name: 'A' },
                sesudah: { role_id: 'new', name: 'A' },
            },
            [],
            [
                { id: 'old', name: 'Operator' },
                { id: 'new', name: 'Supervisor' },
            ],
        ),
        ['Peran · Operator → Supervisor'],
    );
});

test('location corrections retain the latest evidence separately for each event and trip', () => {
    const ids = currentLocationIds([
        { id: 1, event: 'hauling', reference_id: 'A' },
        { id: 5, event: 'hauling', reference_id: 'A' },
        { id: 2, event: 'handover', reference_id: 'A' },
        { id: 3, event: 'hauling', reference_id: 'B' },
        { id: 4, event: 'hauling', reference_id: 'A' },
    ]);
    assert.deepEqual(ids, new Set([5, 2, 3]));
    assert.equal(currentLocationIds([]).size, 0);
});
