import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { compileTemplate, parse } from '@vue/compiler-sfc';
import { twMerge } from 'tailwind-merge';

const root = fileURLToPath(new URL('../../resources/js/', import.meta.url));
const read = (relative) => readFileSync(join(root, relative), 'utf8');
const pages = (dir) =>
    readdirSync(dir, { withFileTypes: true }).flatMap((entry) =>
        entry.isDirectory()
            ? pages(join(dir, entry.name))
            : entry.name.endsWith('.vue')
              ? [join(dir, entry.name)]
              : [],
    );

test('operational page gutters stay at 16px instead of expanding at desktop breakpoints', () => {
    const operationalPages = pages(join(root, 'pages/waste-management'));
    for (const file of operationalPages) {
        const source = readFileSync(file, 'utf8');
        assert.doesNotMatch(source, /lg:px-8|lg:py-8/, file);
    }
    assert.match(read('pages/Dashboard.vue'), /max-w-\[1680px\] space-y-4 p-4/);
    assert.match(
        read('pages/waste-management/faba/Dashboard.vue'),
        /max-w-\[1600px\] space-y-4 p-4/,
    );
});

test('compact card spacing is inherited only by authenticated application content', () => {
    const layout = read('layouts/app/AppSidebarLayout.vue');
    assert.match(layout, /\[--card-gap:0\.75rem\]/);
    assert.match(layout, /\[--card-padding:1rem\]/);
    assert.match(
        read('components/ui/card/Card.vue'),
        /gap-\[var\(--card-gap,1\.5rem\)\]/,
    );
    assert.match(
        read('components/ui/card/Card.vue'),
        /py-\[var\(--card-padding,1\.5rem\)\]/,
    );
    for (const part of ['CardHeader', 'CardContent', 'CardFooter']) {
        assert.match(
            read(`components/ui/card/${part}.vue`),
            /px-\[var\(--card-padding,1\.5rem\)\]/,
        );
    }
    for (const file of pages(join(root, 'layouts/auth'))) {
        assert.doesNotMatch(
            readFileSync(file, 'utf8'),
            /--card-gap|--card-padding/,
        );
    }
});

test('explicit flush and custom card spacing still overrides inherited defaults', () => {
    assert.equal(
        twMerge(
            'gap-[var(--card-gap,1.5rem)] py-[var(--card-padding,1.5rem)]',
            'gap-0 py-0',
        ),
        'gap-0 py-0',
    );
    assert.equal(twMerge('px-[var(--card-padding,1.5rem)]', 'px-0'), 'px-0');
    assert.equal(
        twMerge(
            '[.border-b]:pb-[var(--card-padding,1.5rem)]',
            '[.border-b]:pb-0',
        ),
        '[.border-b]:pb-0',
    );
});

test('compact presentation preserves touch controls, focus affordances, and feedback', () => {
    const dashboard = read('pages/Dashboard.vue');
    assert.match(dashboard, /min-h-11/);
    assert.match(dashboard, /focus-visible:outline-2/);
    assert.match(dashboard, /aria-live="polite"/);
    assert.match(dashboard, /@click="refreshDashboard"/);
    assert.match(dashboard, /@change="changePeriod"/);
    assert.match(read('components/ui/input/Input.vue'), /h-9 w-full min-w-0/);
    assert.match(read('components/ui/input/Input.vue'), /text-base/);
    assert.match(
        read('components/ui/button/index.ts'),
        /focus-visible:ring-\[3px\]/,
    );
    assert.match(read('components/dashboard/TaskListPanel.vue'), /min-h-11/);
    assert.match(read('components/dashboard/FabaTrendChart.vue'), /min-h-11/);
});

test('record spacing retains create, export, storage-risk filtering, and labelled controls', () => {
    const source = read('pages/waste-management/records/Index.vue');
    assert.match(source, /aria-label="Tindakan catatan limbah"/);
    assert.match(source, /@click="isCreateDialogOpen = true"/);
    assert.match(source, /@click="exportCsv"/);
    assert.match(source, /changeAttention\('expiring_soon'\)/);
    assert.match(source, /v-model="searchQuery"/);
    assert.match(source, /@update:model-value="changeAttention"/);
    assert.doesNotMatch(source, /<div class="p-3 lg:p-4">/);
});

test('affected templates compile across dashboard, lists, forms, and shared cards', () => {
    const files = [
        ...pages(join(root, 'pages/waste-management')),
        ...pages(join(root, 'components/ui/card')),
        ...[
            'pages/Dashboard.vue',
            'components/dashboard/CompactStat.vue',
            'components/dashboard/WasteFlowChart.vue',
            'components/dashboard/FabaTrendChart.vue',
            'components/dashboard/TaskListPanel.vue',
            'components/waste-management/WorkflowNavigation.vue',
            'components/waste-management/FabaTransactionFilters.vue',
            'components/waste-management/FabaTransactionDecision.vue',
            'components/waste-management/TransactionActions.vue',
            'components/ui/table/Table.vue',
            'layouts/app/AppSidebarLayout.vue',
        ].map((file) => join(root, file)),
    ];
    for (const file of files) {
        const { descriptor, errors } = parse(readFileSync(file, 'utf8'), {
            filename: file,
        });
        assert.deepEqual(errors, [], file);
        const compiled = compileTemplate({
            source: descriptor.template.content,
            filename: file,
            id: 'compact-spacing-regression',
        });
        assert.deepEqual(compiled.errors, [], file);
    }
});

test('form cards do not stack large content padding on top of the card padding', () => {
    for (const file of [
        'records/Create.vue',
        'faba/adjustments/Create.vue',
        'faba/adjustments/Edit.vue',
        'faba/production/Create.vue',
        'faba/production/Edit.vue',
        'faba/utilization/Create.vue',
        'faba/utilization/Edit.vue',
    ]) {
        const source = read(`pages/waste-management/${file}`);
        assert.match(source, /<CardContent class="space-y-4 px-4 py-0">/, file);
        assert.doesNotMatch(
            source,
            /<CardContent class="(?:space-y-6 )?p-[68]">/,
            file,
        );
        assert.doesNotMatch(source, /<form[^>]*space-y-[68]/, file);
    }
});

test('task queues prefer actionable work and respect read, decision and plan permissions', async () => {
    const { operationalAccess, preferredQueue } =
        await import('../../resources/js/lib/operational-access.ts');
    const access = (permissions, plans = false) =>
        operationalAccess((key) => permissions.includes(key), plans);
    const viewer = access(['waste_records.view_own', 'faba_recaps.view']);
    assert.ok(viewer.records && viewer.recaps);
    assert.ok(
        !viewer.reviewRecords &&
            !viewer.periods &&
            !viewer.plans &&
            !viewer.reports,
    );
    const reviewer = access(
        ['waste_records.reject', 'waste_hauling.approve'],
        true,
    );
    assert.ok(
        reviewer.reviewRecords && reviewer.reviewHaulings && reviewer.plans,
    );
    assert.ok(!reviewer.records && !reviewer.haulings);
    assert.equal(access(['waste_hauling.approve']).plans, false);
    assert.equal(access([], true).plans, false);
    assert.equal(preferredQueue([]), undefined);
    const monitor = { count: 8, actionable: false };
    const approval = { count: 1, actionable: true };
    const empty = { count: 0, actionable: true };
    assert.equal(preferredQueue([monitor, approval]), approval);
    assert.equal(preferredQueue([empty, monitor]), monitor);
    assert.equal(
        preferredQueue([approval, { ...approval, count: 4 }]).count,
        4,
    );
    const panel = read('components/dashboard/TaskListPanel.vue');
    assert.match(panel, /routes.records.pendingApproval.url/);
    assert.match(panel, /routes.haulings.pendingApproval.url/);
    assert.doesNotMatch(panel, /\?status=/);
});

test('all transaction lists filter by status and reset the active selections', async () => {
    const { ref, computed } = await import('vue');
    const { matchesFabaTransaction } =
        await import('../../resources/js/lib/faba.ts');
    const { default: ts } = await import('typescript');
    for (const module of ['production', 'adjustments', 'utilization']) {
        const source = read(
            'pages/waste-management/faba/' + module + '/Index.vue',
        );
        const section =
            source.slice(
                source.indexOf('const search ='),
                source.indexOf('const breadcrumbItems'),
            ) +
            source.slice(
                source.indexOf('const filteredEntries ='),
                source.indexOf('const totalQuantity ='),
            );
        const code = ts.transpile(section, { target: ts.ScriptTarget.ES2022 });
        const entry = {
            display_number: 'ABC',
            material_type: 'fly_ash',
            movement_type: 'production',
        };
        const entries = ['approved', 'pending_approval', 'rejected'].map(
            (approval_status) => ({ ...entry, approval_status }),
        );
        const ui = Function(
            'ref',
            'computed',
            'matchesFabaTransaction',
            'props',
            code +
                ';return { material, search, movementType, status, filteredEntries, hasFilters, resetFilters };',
        )(ref, computed, matchesFabaTransaction, { entries });
        ui.status.value = 'rejected';
        ui.search.value = 'fly ash';
        assert.deepEqual(ui.filteredEntries.value, [entries[2]]);
        ui.material.value = 'bottom_ash';
        assert.equal(ui.filteredEntries.value.length, 0);
        ui.movementType.value = 'adjustment_in';
        ui.resetFilters();
        assert.equal(ui.hasFilters.value, false);
        assert.equal(ui.filteredEntries.value.length, 3);
    }
});

test('record revisions, transaction decisions and wide tables have accessible controls', () => {
    const edit = read('pages/waste-management/records/Edit.vue');
    assert.match(edit, /import \{ Card, CardContent, CardHeader, CardTitle \}/);
    assert.match(edit, /wasteRecord.rejection_reason/);
    assert.match(edit, /<TransactionActions/);
    for (const module of ['records', 'haulings']) {
        const list = read('pages/waste-management/' + module + '/Index.vue');
        assert.match(list, /hasActiveFilters \|\| sortKey/);
        assert.match(list, /type="search"/);
    }
    const decision = read(
        'components/waste-management/FabaTransactionDecision.vue',
    );
    assert.match(decision, /approval.processing \|\| rejection.processing/);
    assert.match(decision, /!rejection.rejection_note.trim\(\)/);
    assert.match(decision, /v-if="entry.can_edit"/);
    const table = read('components/ui/table/Table.vue');
    assert.match(table, /el.scrollWidth > el.clientWidth/);
    assert.match(table, /:tabindex="scrollable \? 0 : undefined"/);
    const navigation = read(
        'components/waste-management/WorkflowNavigation.vue',
    );
    assert.match(navigation, /filter\(\(step\) => step.allowed\)/);
    assert.match(navigation, /approvals.review.url/);
    assert.match(navigation, /reports.index.url\(\{ query \}\)/);
});

test('shared form controls preserve focus, validation, and touch targets in the workspace', () => {
    const field = read('components/ui/field-control.ts');
    for (const token of [
        'focus-visible:ring-[3px]',
        'aria-invalid:border-destructive',
        'disabled:opacity-50',
        'rounded-lg',
    ]) {
        assert.ok(field.includes(token));
    }
    for (const control of [
        'input/Input',
        'select/SelectTrigger',
        'textarea/Textarea',
    ]) {
        assert.match(
            read('components/ui/' + control + '.vue'),
            /cn\(\s*fieldControl,/,
        );
    }
    assert.match(read('css/design-tokens.css'), /--touch-target: 2.75rem/);
    assert.match(read('../css/app.css'), /min-height: var\(--touch-target\)/);
    assert.match(read('components/ui/badge/index.ts'), /warning:.*amber/);
    assert.match(read('components/ui/badge/index.ts'), /success:.*emerald/);
});
