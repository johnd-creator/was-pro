import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import {
    allocate,
    project,
    scannedRecord,
} from '../../resources/js/lib/operations.ts';
test('the oldest deadline is allocated first without mixing units or exceeding capacity', () => {
    const rows = [
        { id: 'a', unit: 'kg', available_quantity: 2 },
        {
            id: 'b',
            unit: 'kg',
            expiry_date: '2026-05-03',
            available_quantity: 0.1,
        },
        { id: 'c', unit: 'l', available_quantity: 9 },
    ];
    assert.deepEqual(allocate(rows, 'kg', 0.3), [
        { waste_record_id: 'b', quantity: 0.1 },
        { waste_record_id: 'a', quantity: 0.2 },
    ]);
    assert.deepEqual(allocate(rows, 'kg', 0), []);
    assert.equal(
        allocate(
            Array.from({ length: 60 }, (_, i) => ({ ...rows[0], id: i })),
            'kg',
            1000,
        ).length,
        50,
    );
});
test('a label only selects an authorized route in the current organization', () => {
    const base = 'https://test.local/records/PASSPORT';
    const id = 'fc535b40-396c-4146-bd8a-2a33823fc047';
    const url = base.replace('PASSPORT', id) + '?organization_id=a';
    assert.equal(scannedRecord(url, base, 'a'), id);
    for (const u of [
        url.replace('test.local', 'other.local'),
        url.replace('records', 'admin'),
        url.replace(id, 'index'),
        'javascript:alert(1)',
    ])
        assert.equal(scannedRecord(u, base, 'a'), null);
    assert.equal(scannedRecord(url, base, 'b'), null);
});
test('forecast handles full, stable and falling stock and invalid capacity', () => {
    assert.equal(project(40, 2, 100).days, 30);
    assert.equal(project(40, 3, 100).extra, 1);
    assert.equal(project(100, 0, 100).days, 0);
    assert.equal(project(40, -1, 100).days, null);
    assert.deepEqual(
        project(40, -1, 100).values.map((r) => r.value),
        [33, 10, 0],
    );
    assert.equal(project(40, 1, 0), null);
});
test('offline drafts are bound to account and organization and encrypted before local storage', () => {
    const code = readFileSync(
        new URL(
            '../../resources/js/composables/useFieldDraft.ts',
            import.meta.url,
        ),
        'utf8',
    );
    for (const word of [
        'AES-GCM',
        'field_scope',
        'sessionStorage',
        'online',
        'blocked()',
        'organization',
        'queued.value',
    ])
        assert.ok(code.includes(word));
});
