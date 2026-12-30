import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse, compileScript, compileTemplate } from '@vue/compiler-sfc';
const source = readFileSync(
    'resources/js/pages/waste-management/b3/Dashboard.vue',
    'utf8',
);
test('B3 dashboard keeps date range and paginates priority using committed dates', () => {
    assert.match(source, /start_date: props.report.start_date/);
    assert.match(source, /end_date: props.report.end_date/);
    assert.doesNotMatch(source, /slice\(0, 7\)/);
    assert.match(source, /attention_page: attentionPage/);
    assert.match(source, /start.value = props.report.start_date/);
    assert.match(source, /end.value = props.report.end_date/);
    assert.match(source, /apply\(value\)/);
    assert.match(source, /attentionPagination.current_page - 1/);
    assert.match(source, /attentionPagination.current_page \+ 1/);
    assert.match(source, /aria-label="Halaman prioritas"/);
});
test('B3 prioritizes actionable details and keeps semantics explicit', () => {
    assert.ok(
        source.indexOf('id="b3-attention"') <
            source.indexOf('Rincian neraca per jenis limbah'),
    );
    assert.match(source, /grid grid-cols-2 gap-3/);
    assert.match(source, /Catatan bersisa/);
    assert.match(source, /Semua status/);
    assert.match(source, /Saldo\s+disetujui/);
    assert.match(source, /v-if="stats.anomaly_count > 0"/);
    assert.match(source, /Lewat /);
    assert.match(source, /Batas hari ini/);
    assert.match(source, /Batas belum tersedia/);
    assert.doesNotMatch(source, /\{\{ item.input_by \}\}/);
    assert.match(source, /<details[\s\S]*?Rincian neraca per jenis limbah/);
    assert.match(source, /<details\s+id="b3-recent"/);
    assert.match(source, /role="alert"/);
});
test('B3 Vue script and template compile', () => {
    const { descriptor, errors } = parse(source);
    assert.deepEqual(errors, []);
    const script = compileScript(descriptor, { id: 'b3-clean' });
    const template = compileTemplate({
        source: descriptor.template.content,
        filename: 'B3Dashboard.vue',
        id: 'b3-clean',
        compilerOptions: { bindingMetadata: script.bindings },
    });
    assert.deepEqual(template.errors, []);
});
