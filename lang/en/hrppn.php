<?php

return [
    'app' => [
        'name' => 'HRPPN',
        'full_name' => 'Pertubuhan Peladang Negeri Terengganu HR & Payroll System',
        'tagline' => 'Integrated Human Resource & Payroll Management for PPNT & PPK',
    ],

    'nav' => [
        'dashboard' => 'Dashboard',
        'groups' => [
            'organization' => 'Organization',
            'security' => 'Security & Access',
            'system' => 'System & Audit',
        ],
    ],

    'tenancy' => [
        'active_branch' => 'Active Branch',
        'branch_logo_alt' => 'Branch Logo',
    ],

    'locale' => [
        'switch_to' => 'Switch Language',
        'ms' => 'BM',
        'en' => 'EN',
        'ms_full' => 'Bahasa Melayu',
        'en_full' => 'English',
    ],

    'auth' => [
        'login_heading' => 'Sign in to HRPPN',
        'login_subheading' => 'Pertubuhan Peladang Negeri Terengganu (PPNT) & PPK Branches',
        'session_expired_title' => 'Session Expired',
        'session_expired_body' => 'You have been automatically signed out due to inactivity.',
        'account_inactive' => 'Your account is inactive. Please contact the system administrator.',
        'two_factor_required_banner' => 'Two-Factor Authentication (2FA) is mandatory for administrative roles before continuing.',
    ],

    'enums' => [
        'branch_type' => [
            'PPN' => 'PPN (State Headquarters)',
            'PPK' => 'PPK (Area Branch)',
        ],
        'system_role' => [
            'super_admin' => 'Super Admin',
            'hr_ppn' => 'HR PPN (State)',
            'branch_admin' => 'Branch Admin (PPK Admin)',
            'payroll_officer' => 'Branch Payroll Officer',
            'branch_approver' => 'Branch Approver / Manager',
            'supervisor' => 'Supervisor / Unit Head',
            'staff' => 'Staff (ESS)',
            'auditor' => 'Auditor (Read-Only)',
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
            'sunday' => 'Sunday',
            'monday' => 'Monday',
            'tuesday' => 'Tuesday',
            'wednesday' => 'Wednesday',
            'thursday' => 'Thursday',
            'friday' => 'Friday',
            'saturday' => 'Saturday',
        ],
    ],

    'common' => [
        'yes' => 'Yes',
        'no' => 'No',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'global' => 'Global (All Branches)',
        'created_at' => 'Created At',
        'updated_at' => 'Updated At',
        'actions' => 'Actions',
        'none' => 'None',
    ],

    'resources' => [
        'branch' => [
            'label' => 'Branch',
            'plural' => 'Branches',
            'sections' => [
                'identity' => 'Branch Information',
                'statutory' => 'Statutory Employer Numbers',
                'schedule' => 'State & Rest Day Settings',
            ],
            'fields' => [
                'type' => 'Entity Type',
                'code' => 'Branch Code',
                'name' => 'Branch Name',
                'district' => 'District',
                'state_code' => 'State Code',
                'address' => 'Address',
                'phone' => 'Phone Number',
                'email' => 'Official Email',
                'logo_path' => 'Branch Logo',
                'epf_employer_no' => 'EPF Employer No.',
                'socso_employer_no' => 'SOCSO Employer No.',
                'lhdn_employer_no' => 'LHDN Employer No. (E)',
                'hrdf_no' => 'HRD Corp / HRDF No. (Optional)',
                'weekend_days' => 'Weekly Rest Days',
                'is_active' => 'Active Status',
            ],
            'helpers' => [
                'weekend_days' => 'Terengganu default rest days are Friday & Saturday (working days Sunday–Thursday).',
            ],
        ],
        'user' => [
            'label' => 'User',
            'plural' => 'Users',
            'sections' => [
                'account' => 'Account Information',
                'access' => 'Branch Access & Role',
                'security' => 'Security & 2FA',
            ],
            'fields' => [
                'name' => 'Full Name',
                'email' => 'Email Address',
                'password' => 'Password',
                'password_confirmation' => 'Confirm Password',
                'locale' => 'Interface Language',
                'is_active' => 'Active Account',
                'branches' => 'Authorized Branches',
                'role' => 'Current Branch Role',
                'two_factor_status' => '2FA Status',
                'two_factor_enabled' => '2FA Enabled',
                'two_factor_disabled' => 'Not Enabled',
                'last_login_at' => 'Last Login',
                'last_activity_at' => 'Last Activity',
            ],
        ],
        'setting' => [
            'label' => 'Setting',
            'plural' => 'System Settings',
            'fields' => [
                'scope' => 'Setting Scope',
                'branch' => 'Branch',
                'group' => 'Group',
                'key' => 'Setting Key',
                'value' => 'Value',
                'type' => 'Data Type',
                'is_encrypted' => 'Encrypted',
                'description_ms' => 'Description (BM)',
                'description_en' => 'Description (EN)',
            ],
            'scopes' => [
                'branch' => 'Current Branch',
                'global' => 'Global (State-Wide)',
            ],
            'types' => [
                'string' => 'String',
                'integer' => 'Integer',
                'boolean' => 'Boolean',
                'json' => 'JSON',
            ],
        ],
        'activity' => [
            'label' => 'Audit Log',
            'plural' => 'Audit Logs',
            'fields' => [
                'log_name' => 'Category',
                'event' => 'Event',
                'description' => 'Description',
                'subject_type' => 'Subject Model',
                'subject_id' => 'Subject ID',
                'causer' => 'Performed By',
                'branch' => 'Branch',
                'attribute_changes' => 'Attribute Changes',
                'properties' => 'Metadata',
                'created_at' => 'Recorded At',
            ],
        ],
    ],

    'widgets' => [
        'overview' => [
            'active_branch' => 'Active Branch',
            'branch_users' => 'Branch Users',
            'branch_settings' => 'Branch Settings',
            'recent_audits' => 'Branch Audit Records',
            'weekend_prefix' => 'Rest days:',
            'total_active_branches' => ':count active branches registered',
            'two_factor_status' => 'Your 2FA Status',
            'two_factor_active' => '2FA Protected',
            'two_factor_inactive' => 'Not Enabled',
        ],
    ],
];
