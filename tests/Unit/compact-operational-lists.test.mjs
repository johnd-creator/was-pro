import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const page = (name) =>
    readFileSync(
        new URL(
            `../../resources/js/pages/waste-management/${name}.vue`,
            import.meta.url,
        ),
        'utf8',
    ).replace(/\s+/g, ' ');

test('list summaries retain status and risk data without duplicated hero cards', () => {
    for (const name of ['records/Index', 'haulings/Index']) {
        const text = page(name);
        assert.doesNotMatch(
            text,
            /wm-hero-record-card|Panel Filter|Tabel Aktif/,
        );
        assert.match(text, /aria-label="Ringkasan/);
        assert.match(text, /v-for="record in paginatedRecords"/);
    }
    const records = page('records/Index');
    for (const value of [
        'recordSummary.total',
        'totalDraftRecords',
        'totalPendingRecords',
        'totalExpiredRecords',
        'totalExpiringSoonRecords',
        'filters.as_of',
    ])
        assert.ok(records.includes(value), value);
    assert.match(records, /changeAttention\('expired'\)/);
    assert.match(records, /changeAttention\('expiring_soon'\)/);
});

test('hauling rows suppress only zero-valued supplemental quantities', () => {
    const text = page('haulings/Index');
    assert.match(text, /Number\(\s*record.pending_actual_quantity,?\s*\) > 0/);
    assert.match(text, /Number\(\s*record.plan_reserved_quantity,?\s*\) > 0/);
    assert.match(text, /record.remaining_quantity/);
});

test('approval lists preserve actions and explain plan versus actual consequences in Indonesian', () => {
    const hauling = page('haulings/PendingApproval');
    assert.doesNotMatch(
        hauling,
        />\s*(Review|Quantity)|title="Approval|Antrean approval/,
    );
    assert.match(hauling, /Rencana mengalokasikan limbah, bukan mengurangi/);
    assert.match(hauling, /Saldo berkurang setelah realisasi disetujui/);
    assert.match(hauling, /plansAvailable/);
    const records = page('records/PendingApproval');
    assert.doesNotMatch(
        records,
        /Rute Cepat|Cara pakai|triage cepat|Review aktif/,
    );
    assert.match(records, /approveRecord\(\s*record,?\s*\)/);
    assert.match(records, /openRejectDialog\(\s*record,?\s*\)/);
    assert.match(records, /rejectionError/);
});
