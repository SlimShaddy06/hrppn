<?php

return [
    'app' => [
        'name' => 'HRPPN',
        'full_name' => 'Sistem HR & Payroll Pertubuhan Peladang Negeri Terengganu',
        'tagline' => 'Pengurusan Sumber Manusia & Gaji Bersepadu PPNT & PPK',
    ],

    'nav' => [
        'dashboard' => 'Papan Pemuka',
        'groups' => [
            'organization' => 'Organisasi',
            'security' => 'Keselamatan & Akses',
            'system' => 'Sistem & Audit',
        ],
    ],

    'tenancy' => [
        'active_branch' => 'Cawangan Aktif',
        'branch_logo_alt' => 'Logo Cawangan',
    ],

    'locale' => [
        'switch_to' => 'Tukar Bahasa',
        'ms' => 'BM',
        'en' => 'EN',
        'ms_full' => 'Bahasa Melayu',
        'en_full' => 'English',
    ],

    'auth' => [
        'login_heading' => 'Log Masuk HRPPN',
        'login_subheading' => 'Pertubuhan Peladang Negeri Terengganu (PPNT) & Cawangan PPK',
        'session_expired_title' => 'Sesi Tamat Tempoh',
        'session_expired_body' => 'Anda telah dilog keluar secara automatik kerana tidak aktif.',
        'account_inactive' => 'Akaun anda tidak aktif. Sila hubungi pentadbir sistem.',
        'two_factor_required_banner' => 'Pengesahan Dua Faktor (2FA) diwajibkan untuk peranan pentadbir sebelum meneruskan.',
    ],

    'enums' => [
        'branch_type' => [
            'PPN' => 'PPN (Ibu Pejabat Negeri)',
            'PPK' => 'PPK (Cawangan Kawasan)',
        ],
        'system_role' => [
            'super_admin' => 'Super Admin',
            'hr_ppn' => 'HR PPN (Negeri)',
            'branch_admin' => 'Pentadbir Cawangan (PPK Admin)',
            'payroll_officer' => 'Pegawai Payroll Cawangan',
            'branch_approver' => 'Pelulus / Pengurus Cawangan',
            'supervisor' => 'Penyelia / Ketua Unit',
            'staff' => 'Staf (ESS)',
            'auditor' => 'Auditor (Baca Sahaja)',
        ],
        'district' => [
            'besut' => 'Besut',
            'setiu' => 'Setiu',
            'kuala_nerus' => 'Kuala Nerus',
            'kuala_terengganu' => 'Kuala Terengganu',
            'marang' => 'Marang',
            'hulu_terengganu' => 'Hulu Terengganu',
            'dungun' => 'Dungun',
            'kemaman' => 'Kemaman',
        ],
        'day_of_week' => [
            'sunday' => 'Ahad',
            'monday' => 'Isnin',
            'tuesday' => 'Selasa',
            'wednesday' => 'Rabu',
            'thursday' => 'Khamis',
            'friday' => 'Jumaat',
            'saturday' => 'Sabtu',
        ],
    ],

    'common' => [
        'yes' => 'Ya',
        'no' => 'Tidak',
        'active' => 'Aktif',
        'inactive' => 'Tidak Aktif',
        'global' => 'Global (Semua Cawangan)',
        'created_at' => 'Dicipta Pada',
        'updated_at' => 'Dikemas Kini Pada',
        'actions' => 'Tindakan',
        'none' => 'Tiada',
    ],

    'resources' => [
        'branch' => [
            'label' => 'Cawangan',
            'plural' => 'Cawangan',
            'sections' => [
                'identity' => 'Maklumat Cawangan',
                'statutory' => 'Nombor Majikan Berkanun',
                'schedule' => 'Tetapan Negeri & Hari Rehat',
            ],
            'fields' => [
                'type' => 'Jenis Entiti',
                'code' => 'Kod Cawangan',
                'name' => 'Nama Cawangan',
                'district' => 'Daerah',
                'state_code' => 'Kod Negeri',
                'address' => 'Alamat',
                'phone' => 'No. Telefon',
                'email' => 'E-mel Rasmi',
                'logo_path' => 'Logo Cawangan',
                'epf_employer_no' => 'No. Majikan KWSP',
                'socso_employer_no' => 'No. Majikan PERKESO',
                'lhdn_employer_no' => 'No. Majikan LHDN (E)',
                'hrdf_no' => 'No. HRD Corp / HRDF (Pilihan)',
                'weekend_days' => 'Hari Rehat Mingguan',
                'is_active' => 'Status Aktif',
            ],
            'helpers' => [
                'weekend_days' => 'Lalai negeri Terengganu ialah Jumaat & Sabtu (hari bekerja Ahad–Khamis).',
            ],
        ],
        'user' => [
            'label' => 'Pengguna',
            'plural' => 'Pengguna',
            'sections' => [
                'account' => 'Maklumat Akaun',
                'access' => 'Akses Cawangan & Peranan',
                'security' => 'Keselamatan & 2FA',
            ],
            'fields' => [
                'name' => 'Nama Penuh',
                'email' => 'Alamat E-mel',
                'password' => 'Kata Laluan',
                'password_confirmation' => 'Sahkan Kata Laluan',
                'locale' => 'Bahasa Antaramuka',
                'is_active' => 'Akaun Aktif',
                'branches' => 'Cawangan Dibenarkan',
                'role' => 'Peranan Cawangan Semasa',
                'two_factor_status' => 'Status 2FA',
                'two_factor_enabled' => '2FA Diaktifkan',
                'two_factor_disabled' => 'Belum Diaktifkan',
                'last_login_at' => 'Log Masuk Terakhir',
                'last_activity_at' => 'Aktiviti Terakhir',
            ],
        ],
        'setting' => [
            'label' => 'Tetapan',
            'plural' => 'Tetapan Sistem',
            'fields' => [
                'scope' => 'Skop Tetapan',
                'branch' => 'Cawangan',
                'group' => 'Kumpulan',
                'key' => 'Kunci Tetapan',
                'value' => 'Nilai',
                'type' => 'Jenis Data',
                'is_encrypted' => 'Disulitkan',
                'description_ms' => 'Penerangan (BM)',
                'description_en' => 'Penerangan (EN)',
            ],
            'scopes' => [
                'branch' => 'Cawangan Semasa',
                'global' => 'Global (Seluruh Negeri)',
            ],
            'types' => [
                'string' => 'Teks',
                'integer' => 'Nombor Bulat',
                'boolean' => 'Ya / Tidak',
                'json' => 'JSON',
            ],
        ],
        'activity' => [
            'label' => 'Log Audit',
            'plural' => 'Log Audit',
            'fields' => [
                'log_name' => 'Kategori',
                'event' => 'Peristiwa',
                'description' => 'Penerangan',
                'subject_type' => 'Model Subjek',
                'subject_id' => 'ID Subjek',
                'causer' => 'Dilakukan Oleh',
                'branch' => 'Cawangan',
                'attribute_changes' => 'Perubahan Nilai',
                'properties' => 'Metadata Tambahan',
                'created_at' => 'Masa Direkod',
            ],
        ],
    ],

    'widgets' => [
        'overview' => [
            'active_branch' => 'Cawangan Aktif',
            'branch_users' => 'Pengguna Cawangan',
            'branch_settings' => 'Tetapan Cawangan',
            'recent_audits' => 'Rekod Audit Cawangan',
            'weekend_prefix' => 'Hari rehat:',
            'total_active_branches' => ':count cawangan aktif berdaftar',
            'two_factor_status' => 'Status 2FA Anda',
            'two_factor_active' => 'Dilindungi 2FA',
            'two_factor_inactive' => 'Belum Aktif',
        ],
    ],
];
