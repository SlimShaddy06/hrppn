<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\LetterTemplate;
use Illuminate\Database\Seeder;

class LetterTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'code' => 'OFFER',
                'name_ms' => 'Surat Tawaran Pelantikan',
                'name_en' => 'Offer of Appointment Letter',
                'subject_ms' => 'TAWARAN PELANTIKAN JAWATAN {{jawatan}}',
                'subject_en' => 'OFFER OF APPOINTMENT AS {{jawatan}}',
                'body_ms' => "Tuan/Puan {{nama}} ({{no_kp}}),\n\nDengan sukacitanya pihak {{cawangan}} menawarkan jawatan {{jawatan}} di {{jabatan}} berkuat kuasa {{tarikh_lantikan}} dengan gaji pokok permulaan sebanyak {{gaji}} sebulan.\n\nNo. Staf anda ialah {{no_staf}}.",
                'body_en' => "Dear {{nama}} ({{no_kp}}),\n\n{{cawangan}} is pleased to offer you the position of {{jawatan}} in {{jabatan}} effective {{tarikh_lantikan}} with a starting basic salary of {{gaji}} per month.\n\nYour assigned Staff No. is {{no_staf}}.",
            ],
            [
                'code' => 'CONFIRMATION',
                'name_ms' => 'Surat Pengesahan Jawatan',
                'name_en' => 'Confirmation in Service Letter',
                'subject_ms' => 'PENGESAHAN DALAM PERKHIDMATAN - {{nama}} ({{no_staf}})',
                'subject_en' => 'CONFIRMATION IN SERVICE - {{nama}} ({{no_staf}})',
                'body_ms' => "Tuan/Puan {{nama}},\n\nSukacita dimaklumkan bahawa perkhidmatan tuan/puan sebagai {{jawatan}} di {{cawangan}} telah disahkan dalam jawatan berkuat kuasa {{tarikh}} dengan gaji pokok semasa sebanyak {{gaji}}.",
                'body_en' => "Dear {{nama}},\n\nWe are pleased to inform you that your service as {{jawatan}} at {{cawangan}} is hereby confirmed effective {{tarikh}} at your current basic salary of {{gaji}}.",
            ],
            [
                'code' => 'PROMOTION',
                'name_ms' => 'Surat Kenaikan Pangkat',
                'name_en' => 'Promotion Letter',
                'subject_ms' => 'KENAIKAN PANGKAT KE JAWATAN {{jawatan}}',
                'subject_en' => 'PROMOTION TO {{jawatan}}',
                'body_ms' => "Tahniah {{nama}} ({{no_staf}}),\n\nPihak pengurusan {{cawangan}} meluluskan kenaikan pangkat tuan/puan ke jawatan {{jawatan}} ({{jabatan}}) dengan gaji pokok baharu sebanyak {{gaji}} berkuat kuasa {{tarikh}}.",
                'body_en' => "Congratulations {{nama}} ({{no_staf}}),\n\nThe management of {{cawangan}} is pleased to promote you to {{jawatan}} ({{jabatan}}) with a new basic salary of {{gaji}} effective {{tarikh}}.",
            ],
            [
                'code' => 'TRANSFER',
                'name_ms' => 'Surat Pertukaran Cawangan / Unit',
                'name_en' => 'Transfer Order Letter',
                'subject_ms' => 'ARAHAN PERTUKARAN PENEMPATAN - {{nama}}',
                'subject_en' => 'TRANSFER NOTIFICATION - {{nama}}',
                'body_ms' => "Tuan/Puan {{nama}} ({{no_staf}}),\n\nTuan/puan ditempatkan ke {{cawangan}} ({{jabatan}}) sebagai {{jawatan}} berkuat kuasa {{tarikh}}.",
                'body_en' => "Dear {{nama}} ({{no_staf}}),\n\nYou are hereby transferred to {{cawangan}} ({{jabatan}}) as {{jawatan}} effective {{tarikh}}.",
            ],
            [
                'code' => 'SALARY_INCREMENT',
                'name_ms' => 'Surat Kenaikan Gaji Tahunan',
                'name_en' => 'Annual Salary Increment Letter',
                'subject_ms' => 'PELARASAN / KENAIKAN GAJI - {{nama}} ({{no_staf}})',
                'subject_en' => 'SALARY INCREMENT NOTIFICATION - {{nama}} ({{no_staf}})',
                'body_ms' => "Tuan/Puan {{nama}},\n\nSukacita dimaklumkan gaji pokok tuan/puan di {{cawangan}} telah diselaraskan kepada {{gaji}} sebulan berkuat kuasa {{tarikh}}.",
                'body_en' => "Dear {{nama}},\n\nPlease be informed that your monthly basic salary at {{cawangan}} has been revised to {{gaji}} effective {{tarikh}}.",
            ],
            [
                'code' => 'TERMINATION',
                'name_ms' => 'Surat Tamat Perkhidmatan / Pelepasan',
                'name_en' => 'Cessation of Service Letter',
                'subject_ms' => 'PENAMATAN PERKHIDMATAN - {{nama}} ({{no_staf}})',
                'subject_en' => 'CESSATION OF SERVICE - {{nama}} ({{no_staf}})',
                'body_ms' => "Tuan/Puan {{nama}},\n\nAdalah dimaklumkan perkhidmatan tuan/puan sebagai {{jawatan}} di {{cawangan}} tamat pada {{tarikh}}. Pihak organisasi mengucapkan setinggi-tinggi penghargaan atas khidmat bakti tuan/puan.",
                'body_en' => "Dear {{nama}},\n\nPlease be informed that your service as {{jawatan}} with {{cawangan}} concludes on {{tarikh}}. We appreciate your contributions during your tenure.",
            ],
            [
                'code' => 'SALARY_CONFIRMATION',
                'name_ms' => 'Surat Pengesahan Majikan & Gaji',
                'name_en' => 'Employer & Salary Confirmation Letter',
                'subject_ms' => 'PENGESAHAN MAJIKAN DAN GAJI - {{nama}}',
                'subject_en' => 'EMPLOYMENT AND SALARY CONFIRMATION - {{nama}}',
                'body_ms' => "Kepada Sesiapa Yang Berkenaan,\n\nDengan ini disahkan bahawa {{nama}} (No. KP: {{no_kp}}, No. Staf: {{no_staf}}) ialah kakitangan {{cawangan}} sejak {{tarikh_lantikan}} memegang jawatan {{jawatan}} dengan gaji pokok bulanan sebanyak {{gaji}}.",
                'body_en' => "To Whom It May Concern,\n\nThis is to certify that {{nama}} (IC No.: {{no_kp}}, Staff No.: {{no_staf}}) is employed by {{cawangan}} since {{tarikh_lantikan}} as {{jawatan}} with a monthly basic salary of {{gaji}}.",
            ],
        ];

        foreach ($templates as $tpl) {
            LetterTemplate::query()->updateOrCreate(
                ['branch_id' => null, 'code' => $tpl['code']],
                array_merge($tpl, ['is_active' => true]),
            );
        }
    }
}
