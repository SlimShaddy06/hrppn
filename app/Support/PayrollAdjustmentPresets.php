<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\PayrollLineType;

class PayrollAdjustmentPresets
{
    /**
     * @return array<string, array{
     *     type: PayrollLineType,
     *     code: string,
     *     label_ms: string,
     *     label_en: string,
     *     is_epf_applicable: bool,
     *     is_socso_applicable: bool,
     *     is_eis_applicable: bool,
     *     is_pcb_applicable: bool,
     * }>
     */
    public static function all(): array
    {
        return [
            'bonus' => [
                'type' => PayrollLineType::Earning,
                'code' => 'BONUS',
                'label_ms' => 'Bonus Tahunan / Prestasi',
                'label_en' => 'Annual / Performance Bonus',
                'is_epf_applicable' => true,
                'is_socso_applicable' => false,
                'is_eis_applicable' => false,
                'is_pcb_applicable' => true,
            ],
            'bantuan_khas' => [
                'type' => PayrollLineType::Earning,
                'code' => 'BANTUAN',
                'label_ms' => 'Bantuan Khas / Raya',
                'label_en' => 'Special / Festive Aid',
                'is_epf_applicable' => false,
                'is_socso_applicable' => false,
                'is_eis_applicable' => false,
                'is_pcb_applicable' => true,
            ],
            'tunggakan' => [
                'type' => PayrollLineType::Earning,
                'code' => 'TUNGGAKAN',
                'label_ms' => 'Tunggakan Gaji / Kenaikan',
                'label_en' => 'Salary / Increment Arrears',
                'is_epf_applicable' => true,
                'is_socso_applicable' => true,
                'is_eis_applicable' => true,
                'is_pcb_applicable' => true,
            ],
            'elaun_khas' => [
                'type' => PayrollLineType::Earning,
                'code' => 'ELAUN_KHAS',
                'label_ms' => 'Elaun Khas / Tugasan',
                'label_en' => 'Special / Duty Allowance',
                'is_epf_applicable' => true,
                'is_socso_applicable' => true,
                'is_eis_applicable' => true,
                'is_pcb_applicable' => true,
            ],
            'insentif' => [
                'type' => PayrollLineType::Earning,
                'code' => 'INSENTIF',
                'label_ms' => 'Insentif / Komisen',
                'label_en' => 'Incentive / Commission',
                'is_epf_applicable' => true,
                'is_socso_applicable' => true,
                'is_eis_applicable' => true,
                'is_pcb_applicable' => true,
            ],
            'bayaran_balik' => [
                'type' => PayrollLineType::Earning,
                'code' => 'REFUND',
                'label_ms' => 'Bayaran Balik / Pelarasan (Tanpa KWSP)',
                'label_en' => 'Reimbursement / Refund (Non-EPF)',
                'is_epf_applicable' => false,
                'is_socso_applicable' => false,
                'is_eis_applicable' => false,
                'is_pcb_applicable' => false,
            ],
            'pendahuluan' => [
                'type' => PayrollLineType::Deduction,
                'code' => 'ADVANCE',
                'label_ms' => 'Potongan Pendahuluan Gaji',
                'label_en' => 'Salary Advance Recovery',
                'is_epf_applicable' => false,
                'is_socso_applicable' => false,
                'is_eis_applicable' => false,
                'is_pcb_applicable' => false,
            ],
            'potongan_khas' => [
                'type' => PayrollLineType::Deduction,
                'code' => 'DED_KHAS',
                'label_ms' => 'Potongan Khas / Pelarasan',
                'label_en' => 'Special Deduction / Adjustment',
                'is_epf_applicable' => false,
                'is_socso_applicable' => false,
                'is_eis_applicable' => false,
                'is_pcb_applicable' => false,
            ],
            'potongan_lewat' => [
                'type' => PayrollLineType::Deduction,
                'code' => 'LATE_DED',
                'label_ms' => 'Potongan Lewat / Tidak Hadir',
                'label_en' => 'Late / Absence Deduction',
                'is_epf_applicable' => false,
                'is_socso_applicable' => false,
                'is_eis_applicable' => false,
                'is_pcb_applicable' => false,
            ],
            'potongan_lebih_bayar' => [
                'type' => PayrollLineType::Deduction,
                'code' => 'OVERPAY',
                'label_ms' => 'Pelarasan Lebih Bayar Bulan Lepas',
                'label_en' => 'Prior Month Overpayment Recovery',
                'is_epf_applicable' => false,
                'is_socso_applicable' => false,
                'is_eis_applicable' => false,
                'is_pcb_applicable' => false,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $isEn = app()->getLocale() === 'en';
        $options = [];

        foreach (self::all() as $key => $preset) {
            $prefix = $preset['type'] === PayrollLineType::Earning ? '(+)' : '(-)';
            $label = $isEn ? $preset['label_en'] : $preset['label_ms'];
            $options[$key] = "{$prefix} {$label}";
        }

        return $options;
    }

    /**
     * @return array{
     *     type: PayrollLineType,
     *     code: string,
     *     label_ms: string,
     *     label_en: string,
     *     is_epf_applicable: bool,
     *     is_socso_applicable: bool,
     *     is_eis_applicable: bool,
     *     is_pcb_applicable: bool,
     * }|null
     */
    public static function get(?string $key): ?array
    {
        if ($key === null || $key === '') {
            return null;
        }

        return self::all()[$key] ?? null;
    }
}
