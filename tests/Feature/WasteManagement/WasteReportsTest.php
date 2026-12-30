<?php

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WasteHauling;
use App\Models\WasteRecord;
use App\Services\TenantService;
use App\Services\WasteReportService;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->withoutVite();
    $this->organization = Organization::factory()->create();
    $this->tenantService = app(TenantService::class);
    $this->tenantService->createSchema($this->organization->schema_name);
    $this->tenantService->runMigrationsForTenant($this->organization->schema_name, 'database/migrations/tenant');
    $this->tenantService->switchToPublic();
    $this->admin = User::factory()->create([
        'organization_id' => $this->organization->id,
        'role_id' => Role::query()->where('slug', 'super_admin')->value('id'),
        'is_super_admin' => true, 'email_verified_at' => now(),
    ]);
    $this->actingAs($this->admin);
    $this->tenantService->switchToSchema($this->organization->schema_name);
    $this->filters = ['start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'year' => 2026];
});

afterEach(function () {
    $this->tenantService->switchToPublic();
});

function b3ReportUrl(string $name = 'index', array $filters = []): string
{
    return route('waste-management.reports.'.$name, [
        'organization_id' => test()->organization->id, ...test()->filters, ...$filters,
    ]);
}

/**
 * Read the unencrypted page streams emitted by the installed CPDF backend.
 * Assertions inspect the actual UTF-16 text commands, not the HTML input.
 */
function b3PdfPages(string $pdf): array
{
    preg_match_all('/(\d+) 0 obj(.*?)endobj/s', $pdf, $objects, PREG_SET_ORDER);
    $streams = [];
    foreach ($objects as $object) {
        if (preg_match('/stream\r?\n/', $object[2], $start, PREG_OFFSET_CAPTURE)) {
            $dictionary = substr($object[2], 0, $start[0][1]);
            preg_match('/\/Length\s+(\d+)/', $dictionary, $length);
            $stream = substr($object[2], $start[0][1] + strlen($start[0][0]), (int) $length[1]);
            $streams[$object[1]] = str_contains($dictionary, '/FlateDecode') ? gzuncompress($stream) : $stream;
        }
    }
    preg_match_all('/\/Type\s*\/Page\b[^>]*\/Contents\s+(\d+)\s+0\s+R/', $pdf, $pages);

    return array_map(fn (string $id): string => $streams[$id], $pages[1]);
}

function assertB3PdfRows(string $pdf, int $rowCount): array
{
    $pages = b3PdfPages($pdf);
    expect($pages)->not->toBeEmpty();
    $text = implode('\n', $pages);
    for ($index = 1; $index <= $rowCount; $index++) {
        expect(substr_count($text, mb_convert_encoding(sprintf('SRC%04d', $index), 'UTF-16BE')))->toBe(1);
    }
    foreach ($pages as $index => $page) {
        expect($page)->toContain(mb_convert_encoding('Halaman '.($index + 1).' / '.count($pages), 'UTF-16BE'));
    }
    expect(substr_count($text, mb_convert_encoding('Manager Operasi', 'UTF-16BE')))->toBe(1)
        ->and($pages[array_key_last($pages)])->toContain(mb_convert_encoding('Manager Operasi', 'UTF-16BE'));

    return $pages;
}

/**
 * Run memory bounds in a fresh PHP process, not after the suite's retained caches.
 * Use the supported Pest CLI because runtime fluent calls cannot enable isolation.
 */
function runB3ReportMemoryTestInFreshProcess(string $description): bool
{
    if (getenv('WASPRO_REPORT_MEMORY_TEST') === $description) {
        return false;
    }

    $process = new Process([
        PHP_BINARY, base_path('vendor/bin/pest'), __FILE__, '--compact', '--colors=never', '--filter', $description,
    ], base_path(), ['WASPRO_REPORT_MEMORY_TEST' => $description], timeout: 120);
    $process->run();

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())->toMatch('/Tests:\s+1 passed/');

    return true;
}

test('b3 report centre exposes approved scoped balances and normalized filters', function () {
    WasteRecord::factory()->approved()->create(['created_by' => $this->admin->id, 'date' => '2026-10-01', 'quantity' => 2457, 'unit' => 'kg']);
    WasteRecord::factory()->create(['created_by' => $this->admin->id, 'date' => '2026-10-02', 'quantity' => 10, 'status' => 'draft']);
    $this->get(b3ReportUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('waste-management/reports/Index')->has('report.rows', 1)
        ->where('report.organization', $this->organization->name)
        ->where('report.totals.0.incoming', 2457)->where('filters.year', 2026));
});

test('storage report carries previous balance and counts approved actual hauling only', function () {
    $record = WasteRecord::factory()->approved()->create([
        'created_by' => $this->admin->id, 'date' => '2026-09-01', 'quantity' => 2457, 'unit' => 'kg', 'source' => null,
    ]);
    foreach ([['2026-09-20', 457, 'approved'], ['2026-10-15', 500, 'approved'], ['2026-10-20', 1000, 'pending_approval']] as [$date, $amount, $status]) {
        WasteHauling::factory()->create(['waste_record_id' => $record->id, 'created_by' => $this->admin->id, 'hauling_date' => $date, 'quantity' => $amount, 'unit' => 'kg', 'status' => $status]);
    }
    $report = app(WasteReportService::class)->storageReport($this->admin, $this->filters);
    expect($report['entries'])->toHaveCount(2)
        ->and($report['entries'][0]['kind'])->toBe('Saldo awal periode')
        ->and($report['entries'][0]['incoming'])->toBe(0)
        ->and($report['entries'][0]['remaining'])->toBe(2.0)
        ->and($report['entries'][1]['outgoing'])->toBe(0.5)
        ->and($report['entries'][1]['remaining'])->toBe(1.5)
        ->and($report['entries'][1]['source'])->toBe('Tidak tercatat');
});

test('annual report separates nonmass units and reconciles monthly incoming and outgoing without fabricated utilization', function () {
    $record = WasteRecord::factory()->approved()->create(['created_by' => $this->admin->id, 'date' => '2025-12-31', 'quantity' => 1000, 'unit' => 'kg']);
    WasteRecord::factory()->approved()->create(['created_by' => $this->admin->id, 'waste_type_id' => $record->waste_type_id, 'date' => '2026-10-01', 'quantity' => 2000, 'unit' => 'kg']);
    WasteRecord::factory()->approved()->create(['created_by' => $this->admin->id, 'waste_type_id' => $record->waste_type_id, 'date' => '2026-10-01', 'quantity' => 50, 'unit' => 'liter']);
    WasteHauling::factory()->approved()->create(['waste_record_id' => $record->id, 'created_by' => $this->admin->id, 'hauling_date' => '2026-10-31', 'quantity' => 500, 'unit' => 'kg']);
    $report = app(WasteReportService::class)->annualReport($this->admin, $this->filters);
    $ton = collect($report['annual_rows'])->firstWhere('unit', 'ton');
    $liters = collect($report['annual_rows'])->firstWhere('unit', 'liter');
    expect($report['annual_rows'])->toHaveCount(2)
        ->and($ton['opening'])->toBe(1.0)->and($ton['incoming'])->toBe(2.0)
        ->and($ton['outgoing'])->toBe(0.5)->and($ton['closing'])->toBe(2.5)
        ->and($ton['months'][9]['incoming'])->toBe(2.0)->and($ton['months'][9]['outgoing'])->toBe(0.5)
        ->and($ton['balance_percent'])->toBe(100.0)
        ->and($liters['incoming'])->toBe(50.0)
        ->and($report['warnings'][0])->toContain('belum memisahkan pemanfaatan');
});

test('b3 report zero denominator does not create a division error', function () {
    $report = app(WasteReportService::class)->annualReport($this->admin, $this->filters);
    expect($report['annual_rows'])->toBe([]);
    $this->get(b3ReportUrl('balance.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('b3 report exports valid xlsx with literal unsafe-looking text and unsigned pdf', function () {
    $record = WasteRecord::factory()->approved()->create(['created_by' => $this->admin->id, 'date' => '2026-10-01', 'quantity' => 2457, 'unit' => 'kg', 'source' => '=HYPERLINK("https://example.invalid")']);
    $record->wasteType->update(['name' => '=1+1']);
    foreach (['storage.xlsx', 'balance.xlsx'] as $name) {
        $response = $this->get(b3ReportUrl($name));
        $response->assertOk();
        if (getenv('WASPRO_REPORT_VISUAL_QA') === 'true') {
            copy($response->baseResponse->getFile()->getPathname(), sys_get_temp_dir().'/waspro-b3-'.$name);
        }
        $book = IOFactory::load($response->baseResponse->getFile()->getPathname());
        expect($book->getActiveSheet()->getPageSetup()->getOrientation())->toBe('landscape')
            ->and($book->getActiveSheet()->getPageSetup()->getFitToWidth())->toBe(1)
            ->and($book->getActiveSheet()->getColumnDimension('B')->getWidth())->toBeGreaterThan(8);
        expect($book->getActiveSheet()->getStyle($name === 'storage.xlsx' ? 'A7' : 'A5')->getBorders()->getBottom()->getBorderStyle())->toBe('thin');
        $values = $book->getActiveSheet()->toArray();
        $numericValues = [];
        foreach ($book->getActiveSheet()->getCoordinates() as $coordinate) {
            $cell = $book->getActiveSheet()->getCell($coordinate);
            if ($cell->getDataType() === 'n') {
                $numericValues[] = (float) $cell->getValue();
            }
        }
        expect($numericValues)->toContain(2.457);
        expect(collect($values)->flatten()->contains(fn ($value): bool => str_contains((string) $value, '=1+1')))->toBeTrue();
        foreach ($book->getActiveSheet()->getCoordinates() as $coordinate) {
            expect($book->getActiveSheet()->getCell($coordinate)->getDataType())->not->toBe('f');
        }
        $book->disconnectWorksheets();
    }
    foreach (['storage.pdf', 'balance.pdf'] as $name) {
        $response = $this->get(b3ReportUrl($name))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        if (getenv('WASPRO_REPORT_VISUAL_QA') === 'true') {
            file_put_contents(sys_get_temp_dir().'/waspro-b3-'.$name, $response->getContent());
        }
    }
});

test('b3 reports reject invalid dates and years', function () {
    $this->get(b3ReportUrl('storage.pdf', ['end_date' => '2026-09-30']))->assertSessionHasErrors('end_date');
    $this->get(b3ReportUrl('balance.xlsx', ['year' => 1999]))->assertSessionHasErrors('year');
    $this->get(b3ReportUrl('storage.pdf', ['document_date' => 'bad-date']))->assertSessionHasErrors('document_date');
});

test('b3 own-only role cannot export colleagues records', function () {
    $this->tenantService->switchToPublic();
    $role = Role::factory()->create();
    $role->permissions()->attach(Permission::query()->whereIn('slug', ['waste_records.view_own', 'b3_reports.view', 'b3_reports.export'])->pluck('id'));
    $operator = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => $role->id, 'is_super_admin' => false, 'email_verified_at' => now()]);
    $this->tenantService->switchToSchema($this->organization->schema_name);
    WasteRecord::factory()->approved()->create(['created_by' => $this->admin->id, 'date' => '2026-10-01', 'quantity' => 999]);
    WasteRecord::factory()->approved()->create(['created_by' => $operator->id, 'date' => '2026-10-01', 'quantity' => 5]);
    $this->actingAs($operator);
    $this->get(b3ReportUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('report.rows', 1)->where('report.totals.0.incoming', 5));
    $report = app(WasteReportService::class)->annualReport($operator, $this->filters);
    expect($report['annual_rows'])->toHaveCount(1);
});

test('b3 report uses PLN branding only for explicitly configured organization identity', function () {
    $service = app(WasteReportService::class);
    expect($service->context($this->admin, $this->filters)['pln_branding'])->toBeFalse();
    config(['waste-reports.pln_organization_ids' => [$this->organization->id]]);
    expect($service->context($this->admin, $this->filters)['pln_branding'])->toBeTrue();
});

test('standard operator cannot export reports and cannot switch tenant', function () {
    $this->tenantService->switchToPublic();
    $operator = User::factory()->create([
        'organization_id' => $this->organization->id,
        'role_id' => Role::query()->where('slug', 'operator')->value('id'),
        'is_super_admin' => false, 'email_verified_at' => now(),
    ]);
    $supervisor = User::factory()->create([
        'organization_id' => $this->organization->id,
        'role_id' => Role::query()->where('slug', 'supervisor')->value('id'),
        'is_super_admin' => false, 'email_verified_at' => now(),
    ]);
    $other = Organization::factory()->create();
    $this->tenantService->switchToSchema($this->organization->schema_name);
    WasteRecord::factory()->approved()->count(45)->create(['waste_type_id' => \App\Models\WasteType::factory()->create()->id, 'created_by' => $operator->id, 'date' => '2026-10-01']);
    $this->actingAs($operator);
    $this->get(b3ReportUrl())->assertForbidden();
    $this->get(b3ReportUrl('storage.xlsx'))->assertForbidden();
    $this->get(b3ReportUrl('storage.pdf'))->assertForbidden();
    $this->actingAs($supervisor);
    $this->get(b3ReportUrl('storage.xlsx'))->assertOk();
    $this->get(b3ReportUrl('storage.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    foreach (['storage.xlsx', 'storage.pdf', 'balance.xlsx', 'balance.pdf'] as $name) {
        $this->get(b3ReportUrl($name, ['organization_id' => $other->id]))->assertForbidden();
    }
});

test('storage PDF exports all 1001 rows in bounded chunks under 128 megabytes', function () {
    if (runB3ReportMemoryTestInFreshProcess('storage PDF exports all 1001 rows in bounded chunks under 128 megabytes')) {
        return;
    }

    $previousLimit = ini_get('memory_limit');
    ini_set('memory_limit', '128M');
    try {
        expect(ini_get('memory_limit'))->toBe('128M');
        config(['waste-reports.pln_organization_ids' => [$this->organization->id]]);
        WasteRecord::factory()->approved()->count(1001)->sequence(fn ($sequence) => ['source' => sprintf('SRC%04d', $sequence->index + 1)])->create(['waste_type_id' => \App\Models\WasteType::factory()->create()->id, 'created_by' => $this->admin->id, 'date' => '2026-10-01', 'unit' => 'kg']);
        $response = $this->get(b3ReportUrl('storage.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->getContent())->toStartWith('%PDF-');
        assertB3PdfRows($response->getContent(), 1001);
        if (getenv('WASPRO_REPORT_VISUAL_QA') === 'true') {
            file_put_contents(storage_path('bounded-storage-1001.pdf'), $response->getContent());
            file_put_contents(storage_path('bounded-storage-1001-memory.json'), json_encode([
                'peak_bytes' => memory_get_peak_usage(true), 'limit' => ini_get('memory_limit'),
            ]));
        }
        $this->get(b3ReportUrl('storage.xlsx'))->assertOk();
    } finally {
        ini_set('memory_limit', $previousLimit);
    }
});

test('storage PDF preserves empty and exact chunk boundary reports', function (int $rows) {
    if ($rows > 0) {
        WasteRecord::factory()->approved()->count($rows)
            ->sequence(fn ($sequence) => ['source' => sprintf('SRC%04d', $sequence->index + 1).($rows === 21 ? ' '.str_repeat('sumber terverifikasi ', 8) : '')])
            ->create([
                'waste_type_id' => \App\Models\WasteType::factory()->create()->id,
                'created_by' => $this->admin->id, 'date' => '2026-10-01', 'unit' => 'kg',
            ]);
    }
    $response = $this->get(b3ReportUrl('storage.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $pages = assertB3PdfRows($response->getContent(), $rows);
    foreach ($pages as $page) {
        expect($page)->toContain(mb_convert_encoding('LEMBAR KEGIATAN PENYIMPANAN LIMBAH B3', 'UTF-16BE'));
    }
    if ($rows > 0) {
        expect($pages[array_key_last($pages)])->toContain(mb_convert_encoding(sprintf('SRC%04d', $rows), 'UTF-16BE'));
    }
    if ($rows === 0) {
        expect(implode('\n', $pages))->toContain(mb_convert_encoding('Tidak ada catatan', 'UTF-16BE'));
    }
})->with([0, 8, 9, 21]);

test('annual PDF exports complete groups beyond 150 rows', function (int $groups) {
    $row = [
        'code' => 'B105D', 'waste_type' => 'Jenis uji', 'unit' => 'ton',
        'opening' => 1, 'incoming' => 2, 'outgoing' => 1, 'closing' => 2,
        'accounted' => 3, 'available' => 3, 'balance_percent' => 100,
        'anomaly_count' => 0, 'months' => array_fill(0, 12, ['incoming' => 2, 'outgoing' => 1]),
    ];
    $service = app(WasteReportService::class);
    $report = $service->annualReport($this->admin, $this->filters);
    $report['annual_rows'] = array_map(fn ($index) => [...$row, 'sources' => sprintf('SRC%04d', $index)], range(1, max(1, $groups)));
    if ($groups === 0) {
        $report['annual_rows'] = [];
    }
    $this->partialMock(WasteReportService::class, function ($mock) use ($report): void {
        $mock->shouldReceive('annualReport')->once()->andReturn($report);
    });
    $response = $this->get(b3ReportUrl('balance.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    assertB3PdfRows($response->getContent(), $groups);
    if (getenv('WASPRO_REPORT_VISUAL_QA') === 'true') {
        file_put_contents(sys_get_temp_dir().'/waspro-annual-'.$groups.'.pdf', $response->getContent());
    }
})->with([0, 6, 7, 51]);
test('storage PDF still renders 150 rows under 128 megabytes', function () {
    if (runB3ReportMemoryTestInFreshProcess('storage PDF still renders 150 rows under 128 megabytes')) {
        return;
    }

    $previousLimit = ini_get('memory_limit');
    ini_set('memory_limit', '128M');
    try {
        config(['waste-reports.pln_organization_ids' => [$this->organization->id]]);
        WasteRecord::factory()->approved()->count(150)->create([
            'waste_type_id' => \App\Models\WasteType::factory()->create()->id,
            'created_by' => $this->admin->id, 'date' => '2026-10-01',
        ]);
        expect(ini_get('memory_limit'))->toBe('128M');
        $response = $this->get(b3ReportUrl('storage.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        if (getenv('WASPRO_REPORT_VISUAL_QA') === 'true') {
            file_put_contents(sys_get_temp_dir().'/waspro-b3-storage-150.pdf', $response->getContent());
        }
    } finally {
        ini_set('memory_limit', $previousLimit);
    }
});

test('reports use structured source names with unchanged historical fallback', function () {
    $source = \App\Models\WasteSource::create(['name' => 'Workshop BSR', 'is_active' => true]);
    $new = WasteRecord::factory()->approved()->create(['created_by' => $this->admin->id, 'date' => '2026-10-01', 'source_id' => $source->id, 'source' => 'Teks asal lama']);
    $old = WasteRecord::factory()->approved()->create(['created_by' => $this->admin->id, 'date' => '2026-10-02', 'source' => 'Sumber historis']);
    $source->delete();
    $storage = app(WasteReportService::class)->storageReport($this->admin, $this->filters);
    expect(collect($storage['entries'])->pluck('source')->all())->toContain('Workshop BSR', 'Sumber historis');
    $annual = app(WasteReportService::class)->annualReport($this->admin, $this->filters);
    expect(collect($annual['annual_rows'])->pluck('sources')->all())->toContain('Workshop BSR', 'Sumber historis');
    expect($new->fresh()->source)->toBe('Teks asal lama')->and($old->fresh()->source)->toBe('Sumber historis');
});
