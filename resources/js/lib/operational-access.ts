export function operationalAccess(
    has: (permission: string) => boolean,
    plansAvailable: boolean,
) {
    const records =
        has('waste_records.view_all') || has('waste_records.view_own');
    const reviewRecords =
        has('waste_records.approve') || has('waste_records.reject');
    const haulings =
        has('waste_hauling.view_all') || has('waste_hauling.view_own');
    const reviewHaulings =
        has('waste_hauling.approve') || has('waste_hauling.reject');
    return {
        records,
        reviewRecords,
        haulings,
        reviewHaulings,
        plans: plansAvailable && (haulings || reviewHaulings),
        editRecords:
            has('waste_records.edit_all') || has('waste_records.edit_own'),
        periods: has('faba_approvals.view'),
        reviewPeriods:
            has('faba_approvals.approve') || has('faba_approvals.reject'),
        recaps: has('faba_recaps.view'),
        reports: has('faba_reports.export'),
    };
}

export function preferredQueue<
    T extends { count: number; actionable: boolean },
>(queues: T[]): T | undefined {
    return queues.reduce<T | undefined>((best, queue) => {
        if (!best) return queue;
        const priority = queue.count > 0 && queue.actionable;
        const previous = best.count > 0 && best.actionable;
        if (priority !== previous) return priority ? queue : best;
        return queue.count > best.count ? queue : best;
    }, undefined);
}
