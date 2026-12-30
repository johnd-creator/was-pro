import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const read = (file) =>
    readFileSync(
        new URL(`../../resources/js/${file}`, import.meta.url),
        'utf8',
    );
test('record details precede decisions without dropping authorization or rejection validation', () => {
    const page = read('pages/waste-management/records/Show.vue');
    assert.ok(
        page.indexOf('<CardTitle>Informasi catatan') <
            page.indexOf('<CardTitle>Keputusan'),
    );
    assert.match(page, /v-if="canApprove"/);
    assert.match(page, /v-if="canReject"/);
    assert.match(page, /reviewForm.rejection_reason.trim\(\).length </);
    assert.match(page, /form.errors|reviewForm.errors/);
    assert.match(page, /wasteRecord.created_by\?\.name/);
});
test('plan form is optional disclosure but opens for preselected records and validation failures', () => {
    const page = read('pages/waste-management/hauling-plans/Index.vue');
    assert.match(page, /<dialog/);
    assert.match(page, /preselectedRecord \|\| form.hasErrors/);
    assert.match(page, /dialog\.value\?\.showModal\(\)/);
    assert.match(page, /:disabled="!canSubmit"/);
    assert.match(page, /plan-list-title/);
    assert.match(
        page,
        /Saldo berkurang setelah realisasi disetujui supervisor/,
    );
});
test('record form has explicit draft action, field errors and urgent expiry guidance', () => {
    for (const f of [
        'pages/waste-management/records/Create.vue',
        'components/waste-management/CreateWasteRecordForm.vue',
    ]) {
        const page = read(f);
        assert.match(page, /Simpan draf/);
        assert.match(page, /form.errors.quantity/);
        assert.match(page, /expiryInfo/);
        assert.doesNotMatch(
            page,
            /Masukkan jumlah limbah sesuai hasil timbangan/,
        );
    }
    const actual = read(
        'components/waste-management/CreateWasteHaulingForm.vue',
    );
    assert.match(actual, /:max="maximumQuantity"/);
    assert.match(actual, /form.errors.hauling_date/);
    assert.doesNotMatch(actual, /alur lama/);
});
