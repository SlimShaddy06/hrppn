<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BranchType;
use App\Enums\TerengganuDistrict;
use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $weekendDays = config('hrppn.organization.default_weekend_days', ['friday', 'saturday']);

        $branches = [
            [
                'type' => BranchType::PPN,
                'code' => 'PPN',
                'name' => 'Pertubuhan Peladang Negeri Terengganu (Ibu Pejabat)',
                'district' => TerengganuDistrict::KualaTerengganu,
                'address' => 'Tingkat 1-3, Wisma Peladang Terengganu, Jalan Sultan Mohamad, 21100 Kuala Terengganu, Terengganu',
                'phone' => '09-6221122',
                'email' => 'info@ppn.test',
                'epf_employer_no' => '100001234',
                'socso_employer_no' => 'F990001234',
                'lhdn_employer_no' => 'E9000012301',
                'state_code' => 'TRG',
                'weekend_days' => $weekendDays,
                'is_active' => true,
            ],
            [
                'type' => BranchType::PPK,
                'code' => 'PPKBESUT',
                'name' => 'PPK Besut (Contoh)',
                'district' => TerengganuDistrict::Besut,
                'address' => 'Kompleks PPK Besut, 22000 Jerteh, Terengganu',
                'phone' => '09-6971100',
                'email' => 'besut@ppn.test',
                'epf_employer_no' => '100002345',
                'socso_employer_no' => 'F990002345',
                'lhdn_employer_no' => 'E9000023402',
                'state_code' => 'TRG',
                'weekend_days' => $weekendDays,
                'is_active' => true,
            ],
            [
                'type' => BranchType::PPK,
                'code' => 'PPKKTERENGGANU',
                'name' => 'PPK Kuala Terengganu (Contoh)',
                'district' => TerengganuDistrict::KualaTerengganu,
                'address' => 'Kompleks PPK Kuala Terengganu, 20050 Kuala Terengganu, Terengganu',
                'phone' => '09-6223344',
                'email' => 'ktg@ppn.test',
                'epf_employer_no' => '100003456',
                'socso_employer_no' => 'F990003456',
                'lhdn_employer_no' => 'E9000034503',
                'state_code' => 'TRG',
                'weekend_days' => $weekendDays,
                'is_active' => true,
            ],
            [
                'type' => BranchType::PPK,
                'code' => 'PPKKEMAMAN',
                'name' => 'PPK Kemaman (Contoh)',
                'district' => TerengganuDistrict::Kemaman,
                'address' => 'Kompleks PPK Kemaman, 24000 Chukai, Terengganu',
                'phone' => '09-8591122',
                'email' => 'kemaman@ppn.test',
                'epf_employer_no' => '100004567',
                'socso_employer_no' => 'F990004567',
                'lhdn_employer_no' => 'E9000045604',
                'state_code' => 'TRG',
                'weekend_days' => $weekendDays,
                'is_active' => true,
            ],
        ];

        foreach ($branches as $data) {
            Branch::query()->updateOrCreate(
                ['code' => $data['code']],
                $data,
            );
        }
    }
}
