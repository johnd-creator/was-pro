import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

test('plan closure uses Keterangan while preserving its field and required reason', () => {
    const page = readFileSync(
        new URL(
            '../../resources/js/pages/waste-management/hauling-plans/Show.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(page, /<Label for="plan-closure"\s*>Keterangan<\/Label/);
    assert.doesNotMatch(page, /Alasan penutupan sisa/);
    assert.match(page, /v-model="closeForm\.closure_reason"\s+required/);
    assert.match(page, /@submit\.prevent="closePlan"/);
});
