import assert from 'node:assert/strict';
import test from 'node:test';
import { batchState } from '../../resources/js/lib/batch-journey.ts';
const base = {
    status: 'approved',
    quantity: 100,
    approved_hauled_quantity: 40,
    pending_actual_quantity: 15,
    plan_reserved_quantity: 25,
};
test('posted balance differs from the unallocated amount and counts each trip only once', () => {
    assert.deepEqual(batchState(base), {
        stage: 'pending',
        complete: false,
        balance: 60,
        free: 20,
        canAllocate: true,
    });
    assert.equal(
        batchState({ ...base, plan_reserved_quantity: 45 }).canAllocate,
        false,
    );
    assert.equal(
        batchState({ ...base, available_quantity: 99 }).stage,
        'invalid',
    );
    assert.equal(
        batchState({ ...base, plan_reserved_quantity: 46 }).stage,
        'invalid',
    );
});
test('only approved and fully posted records can finish', () => {
    for (const status of ['draft', 'rejected', 'pending_review']) {
        const r = batchState({ ...base, status });
        assert.equal(r.canAllocate, false);
        assert.equal(r.balance, null);
    }
    assert.equal(
        batchState({
            ...base,
            quantity: 0.3,
            approved_hauled_quantity: 0.1,
            plan_reserved_quantity: 0.2,
            pending_actual_quantity: 0,
        }).free,
        0,
    );
    assert.equal(
        batchState({
            ...base,
            approved_hauled_quantity: 100,
            plan_reserved_quantity: 0,
            pending_actual_quantity: 0,
        }).complete,
        true,
    );
});
