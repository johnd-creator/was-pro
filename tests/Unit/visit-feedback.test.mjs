import assert from 'node:assert/strict';
import test from 'node:test';
import { displayDay } from '../../resources/js/lib/date.ts';
import { displayQuantity } from '../../resources/js/lib/quantity.ts';
import {
    failureMessage,
    canRetryRead,
    sameReadContext,
} from '../../resources/js/lib/visit-feedback.ts';

test('missing measurements remain distinguishable from actual zero', () => {
    for (const value of [undefined, null, '', ' ', NaN, Infinity, 'abc']) {
        assert.equal(displayQuantity(value, 'kg'), '—');
    }
    assert.equal(displayQuantity(0, 'L'), '0,00\u00a0L');
    assert.equal(displayQuantity('1234.567', 'ton'), '1.234,567\u00a0ton');
    assert.equal(displayDay('2026-12-31'), '31 Des 2026');
});

test('retry is limited to transient same-origin reads, never mutations or denied requests', () => {
    const url = new URL('https://waspro.test/dashboard?month=2026-12');
    for (const code of [0, 408, 429, 500, 503]) {
        assert.equal(canRetryRead('get', code, url, url.origin), true);
        assert.equal(
            canRetryRead('get', code, url, 'https://other.test'),
            false,
        );
        for (const method of ['post', 'patch', 'put', 'delete']) {
            assert.equal(canRetryRead(method, code, url, url.origin), false);
        }
    }
    for (const code of [401, 403, 404, 419, 422]) {
        assert.equal(canRetryRead('get', code, url, url.origin), false);
    }
    assert.match(failureMessage(403, false), /Akses ditolak/);
    assert.match(failureMessage(0, true), /belum dapat dikonfirmasi/);
    assert.match(failureMessage(0, false), /Koneksi/);
});

test('retry rejects action and unknown GET endpoints and changed identity or tenant', () => {
    for (const path of ['/logout','/user/two-factor-qr-code','/waste-management/records/export','/waste-management/records/create','/waste-management/faba/approve','/admin/users']) {
        const url=new URL(path,'https://waspro.test');
        assert.equal(canRetryRead('get',503,url,url.origin),false);
    }
    assert.equal(sameReadContext('user-a:org-a','user-a:org-b'),false);
    assert.equal(sameReadContext('user-a:org-a','user-b:org-a'),false);
    assert.equal(sameReadContext('',''),false);
    assert.equal(sameReadContext('user-a:org-a','user-a:org-a'),true);
});
