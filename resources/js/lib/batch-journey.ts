export interface Batch {
    status: string;
    quantity: number;
    approved_hauled_quantity: number;
    pending_actual_quantity?: number;
    plan_reserved_quantity?: number;
    available_quantity?: number;
}
const cents = (n = 0) => Math.round(Number(n) * 100);
export function batchState(r: Batch) {
    const total = cents(r.quantity),
        approved = cents(r.approved_hauled_quantity),
        pending = cents(r.pending_actual_quantity),
        plan = cents(r.plan_reserved_quantity);
    const balance = total - approved,
        free = balance - pending - plan;
    const valid =
        total > 0 &&
        [total, approved, pending, plan, free].every(
            (n) => Number.isSafeInteger(n) && n >= 0,
        ) &&
        (r.available_quantity == null || cents(r.available_quantity) === free);
    const posted = r.status === 'approved';
    const complete = valid && posted && balance === 0;
    const stage =
        r.status === 'rejected'
            ? 'rejected'
            : r.status === 'draft'
              ? 'draft'
              : !posted
                ? 'review'
                : !valid
                  ? 'invalid'
                  : complete
                    ? 'complete'
                    : pending
                      ? 'pending'
                      : approved
                        ? 'partial'
                        : plan
                          ? 'planned'
                          : 'ready';
    return {
        stage,
        complete,
        free: valid && posted ? free / 100 : 0,
        balance: valid && posted ? balance / 100 : null,
        canAllocate: valid && posted && free > 0,
    };
}
