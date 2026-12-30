<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Add record review only; preserve all existing role settings and access. */
class CoordinatorRecordReviewSeeder extends Seeder
{
    public const PERMISSION_SLUGS = ['waste_records.approve', 'waste_records.reject'];

    public function run(): void
    {
        (new Role)->getConnection()->transaction(function (): void {
            $role = Role::query()->where('slug', 'coordinator')->where('is_active', true)->lockForUpdate()->first();
            if (! $role) {
                throw new RuntimeException('Koordinator aktif tidak ditemukan. Tidak ada akses yang diubah.');
            }
            $permissions = Permission::query()->active()->whereIn('slug', self::PERMISSION_SLUGS)->pluck('id');
            if ($permissions->count() !== count(self::PERMISSION_SLUGS)) {
                throw new RuntimeException('Izin review catatan belum lengkap. Tidak ada akses yang diubah.');
            }
            $role->permissions()->syncWithoutDetaching($permissions->all());
        });
    }
}
