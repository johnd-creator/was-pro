import assert from 'node:assert/strict';
import test from 'node:test';
import {
    captureBlocked,
    exceptionInput,
    gpsFailure,
    hasEvidenceAccess,
    locationEvidence,
} from '../../resources/js/lib/geo.ts';

function tag(id, event, time, extra = {}) {
    return {
        id,
        event,
        reference_id: 'A',
        quality: 'good',
        has_photo: false,
        latitude: 0,
        longitude: 0,
        created_at: '2026-12-18T' + time + ':00Z',
        ...extra,
    };
}
function activity(module, time) {
    return {
        module,
        reference_id: 'A',
        occurred_at: '2026-12-18T' + time + ':00+07:00',
    };
}

test('audit evidence uses the parent event only, never a receipt, handover, plan or another trip', () => {
    const find = locationEvidence([
        tag(6, 'hauling', '08:04', { reference_id: 'B' }),
        tag(5, 'handover', '08:03'),
        tag(4, 'receipt', '08:02'),
        tag(3, 'hauling', '08:01'),
        tag(2, 'record', '08:00'),
    ]);
    assert.equal(find(activity('waste_haulings', '16:00')).id, 3);
    assert.equal(find(activity('waste_records', '16:00')).id, 2);
    assert.equal(find(activity('waste_hauling_plans', '16:00')), undefined);
    assert.equal(
        locationEvidence([tag(10, 'receipt', '09:00')])(
            activity('waste_records', '16:00'),
        ),
        undefined,
    );
});

test('correction history compares server times with explicit offsets and marks late evidence', () => {
    const find = locationEvidence([
        tag(3, 'record', '08:00', { captured_at: '2026-12-18T06:00:00Z' }),
        tag(1, 'record', '07:00'),
        tag(2, 'record', '08:00'),
    ]);
    assert.equal(find(activity('waste_records', '14:15')).id, 1);
    assert.equal(find(activity('waste_records', '15:00')).id, 3);
    assert.equal(find(activity('waste_records', '14:00')).later, false);
    assert.deepEqual(find(activity('waste_records', '13:00')), {
        id: 1,
        label: 'Bukti pencatatan',
        later: true,
    });
    assert.equal(
        find({
            module: 'waste_records',
            reference_id: 'A',
            occurred_at: 'invalid',
        }),
        undefined,
    );
});

test('a restricted or missing GPS correction must not expose stale coordinates', () => {
    const hidden = {
        id: 2,
        event: 'hauling',
        reference_id: 'A',
        quality: 'good',
        created_at: '2026-12-18T08:00:00Z',
    };
    assert.equal(hasEvidenceAccess(hidden), false);
    const tags = [
        tag(1, 'hauling', '07:00'),
        hidden,
        tag(3, 'hauling', '09:00', {
            quality: 'exception',
            latitude: null,
            longitude: null,
        }),
    ];
    const find = locationEvidence(tags);
    assert.equal(find(activity('waste_haulings', '15:00')).id, null);
    assert.deepEqual(find(activity('waste_haulings', '16:00')), {
        id: 3,
        label: 'Kendala GPS pengangkutan',
        later: false,
    });
});

test('exception keeps photo and note but removes previous coordinates, accuracy and time', () => {
    const photo = new File(['test'], 'bukti.jpg', { type: 'image/jpeg' });
    const current = {
        method: 'gps',
        latitude: 2,
        longitude: 4,
        accuracy: 12,
        captured_at: '2026-12-18T10:00:00Z',
        reason: 'Dalam gudang',
        photo,
    };
    const result = exceptionInput(current);
    assert.deepEqual(result, {
        method: 'exception',
        reason: 'Dalam gudang',
        photo,
    });
    assert.strictEqual(result.photo, photo);
    assert.equal(exceptionInput(null).method, 'exception');
});

test('busy and stale captures block submission until an explicit decision', () => {
    assert.equal(captureBlocked(true, false), true);
    assert.equal(captureBlocked(false, true), true);
    assert.equal(captureBlocked(false, false), false);
    assert.match(gpsFailure(1), /Izin lokasi/);
    assert.match(gpsFailure(3), /batas waktu/);
    assert.match(gpsFailure(2), /GPS/);
});
