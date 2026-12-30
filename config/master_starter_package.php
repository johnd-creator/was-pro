<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Starter Master Package (MD-02)
    |--------------------------------------------------------------------------
    |
    | Versioned baseline copied once into a tenant schema. Vendors, agreements,
    | opening balances, capacities, users, and transactions are intentionally
    | excluded. Entries marked approved=false are skipped until signed off by
    | the process owner.
    |
    */
    'package_key' => 'waspro_standard',
    'version' => '1.0.0',

    'entries' => [
        // Categories (parent)
        [
            'entry_key' => 'category.b3_umum',
            'entity_type' => 'waste_category',
            'approved' => true,
            'data' => [
                'code' => 'B3-UMUM',
                'name' => 'Limbah B3 Umum',
                'description' => 'Klasifikasi awal limbah B3 operasional.',
                'is_active' => true,
            ],
        ],
        [
            'entry_key' => 'category.b3_oli_pelumas',
            'entity_type' => 'waste_category',
            'approved' => true,
            'data' => [
                'code' => 'B3-OLI',
                'name' => 'Oli & Pelumas Bekas',
                'description' => 'Klasifikasi awal limbah minyak dan pelumas bekas.',
                'is_active' => true,
            ],
        ],

        // Characteristics (parent)
        [
            'entry_key' => 'characteristic.mudah_terbakar',
            'entity_type' => 'waste_characteristic',
            'approved' => true,
            'data' => [
                'code' => 'FLAM',
                'name' => 'Mudah Terbakar',
                'description' => 'Karakteristik limbah mudah terbakar.',
                'is_hazardous' => true,
                'is_active' => true,
            ],
        ],
        [
            'entry_key' => 'characteristic.beracun',
            'entity_type' => 'waste_characteristic',
            'approved' => true,
            'data' => [
                'code' => 'TOX',
                'name' => 'Beracun',
                'description' => 'Karakteristik limbah beracun.',
                'is_hazardous' => true,
                'is_active' => true,
            ],
        ],

        // Waste sources (candidate locations; owner may activate/adjust)
        [
            'entry_key' => 'source.bengkel',
            'entity_type' => 'waste_source',
            'approved' => true,
            'data' => [
                'name' => 'Bengkel',
                'is_active' => true,
            ],
        ],
        [
            'entry_key' => 'source.gudang',
            'entity_type' => 'waste_source',
            'approved' => true,
            'data' => [
                'name' => 'Gudang',
                'is_active' => true,
            ],
        ],

        // Waste types (child of category & optional characteristic)
        [
            'entry_key' => 'type.oli_bekas',
            'entity_type' => 'waste_type',
            'approved' => true,
            'parent_category_key' => 'category.b3_oli_pelumas',
            'parent_characteristic_key' => 'characteristic.mudah_terbakar',
            'data' => [
                'code' => 'B105d',
                'name' => 'Minyak Pelumas Bekas',
                'description' => 'Contoh referensi awal; sesuaikan masa simpan sesuai izin organisasi.',
                'storage_period_days' => 90,
                'transport_cost' => 0,
                'is_active' => true,
            ],
        ],

        // FABA internal destinations (permanent slug)
        [
            'entry_key' => 'faba_destination.area_internal',
            'entity_type' => 'faba_internal_destination',
            'approved' => true,
            'data' => [
                'slug' => 'area-internal',
                'name' => 'Area Internal',
                'description' => 'Tujuan pemanfaatan internal awal.',
                'is_active' => true,
            ],
        ],

        // FABA purposes (permanent slug)
        [
            'entry_key' => 'faba_purpose.urugan_konstruksi',
            'entity_type' => 'faba_purpose',
            'approved' => true,
            'data' => [
                'slug' => 'urugan-konstruksi',
                'name' => 'Urugan / Konstruksi',
                'description' => 'Peruntukan pemanfaatan FABA awal.',
                'is_active' => true,
            ],
        ],
    ],
];
