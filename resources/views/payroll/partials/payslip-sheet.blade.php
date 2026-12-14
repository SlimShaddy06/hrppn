@php
    $fmt = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
@endphp

<div class="sheet">
    <table class="header-table">
        <tr>
            <td style="width: 65%; vertical-align: top;">
                <table class="brand-table">
                    <tr>
                        @if ($branchLogoDataUri)
                            <td style="width: 48px; vertical-align: middle; padding-right: 10px;">
                                <img src="{{ $branchLogoDataUri }}" alt="{{ $branch->name }}" style="height: 44px; width: 44px;">
                            </td>
                        @endif
                        <td style="vertical-align: middle;">
                            <div class="org-title">{{ $branch ? "{$branch->code} — {$branch->name}" : 'HRPPN' }}</div>
                            <div class="org-sub">Pertubuhan Peladang Negeri Terengganu (PPN)</div>
                            @if ($branch?->address)
                                <div class="org-sub">{{ $branch->address }}</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
            <td style="width: 35%; text-align: right; vertical-align: top;">
                <span class="badge">SLIP GAJI / PAYSLIP</span>
                <div class="period">{{ $run->period_label }}</div>
                <div class="org-sub">{{ $run->status->getLabel() }}</div>
            </td>
        </tr>
    </table>

    <table class="info-grid-table">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 8px;">
                <table class="meta-table">
                    <tr>
                        <td class="meta-label">No. Staf / Staff No.</td>
                        <td class="meta-val">{{ $item->staff_no }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Nama / Name</td>
                        <td class="meta-val">{{ $item->employee_name }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. KP / IC No.</td>
                        <td class="meta-val">{{ $item->ic_no_masked ?? $employee->masked_ic }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Jabatan / Dept.</td>
                        <td class="meta-val">{{ $item->department_name ?? $employment->department?->localized_name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Jawatan / Position</td>
                        <td class="meta-val">{{ $item->position_name ?? $employment->position?->localized_name ?? '-' }}</td>
                    </tr>
                </table>
            </td>
            <td style="width: 50%; vertical-align: top; padding-left: 8px;">
                <table class="meta-table">
                    <tr>
                        <td class="meta-label">Bank</td>
                        <td class="meta-val">{{ $item->bank_name ?? $employee->bank_name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. Akaun / Acc. No.</td>
                        <td class="meta-val">{{ $item->bank_account_no_masked ?? $employee->masked_bank_account }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. KWSP / EPF No.</td>
                        <td class="meta-val">{{ $item->epf_no ?? $employee->epf_no ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. PERKESO / SOCSO</td>
                        <td class="meta-val">{{ $item->socso_no ?? $employee->socso_no ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. Cukai / Tax No.</td>
                        <td class="meta-val">{{ $item->income_tax_no ?? $employee->income_tax_no ?? '-' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="columns-table">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 6px;">
                <div class="box">
                    <div class="box-head">Pendapatan / Earnings</div>
                    <table class="lines-table">
                        @foreach ($earnings as $line)
                            <tr>
                                <td>{{ $line->label_ms }} / {{ $line->label_en }}</td>
                                <td class="amount">{{ $fmt($line->amount_sen) }}</td>
                            </tr>
                        @endforeach
                        <tr class="box-total">
                            <td>Gaji Kasar / Gross Pay</td>
                            <td class="amount">{{ $fmt($item->gross_salary_sen) }}</td>
                        </tr>
                    </table>
                </div>
            </td>
            <td style="width: 50%; vertical-align: top; padding-left: 6px;">
                <div class="box">
                    <div class="box-head">Potongan / Deductions</div>
                    <table class="lines-table">
                        @foreach ($deductions as $line)
                            <tr>
                                <td>{{ $line->label_ms }} / {{ $line->label_en }}</td>
                                <td class="amount">{{ $fmt($line->amount_sen) }}</td>
                            </tr>
                        @endforeach
                        <tr class="box-total">
                            <td>Jumlah Potongan / Total Deductions</td>
                            <td class="amount">{{ $fmt($item->total_deductions_sen) }}</td>
                        </tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <table class="net-box">
        <tr>
            <td>
                <div class="net-title">GAJI BERSIH DIBAYAR / NET PAY</div>
                <div class="net-words">{{ $netInWordsMs }}</div>
                <div class="net-words-sub">{{ $netInWordsEn }}</div>
            </td>
            <td style="text-align: right; vertical-align: middle;">
                <span class="net-amount">{{ $fmt($item->net_salary_sen) }}</span>
            </td>
        </tr>
    </table>

    <table class="columns-table">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 6px;">
                <div class="box">
                    <div class="box-head">Caruman Majikan / Employer Contributions</div>
                    <table class="lines-table">
                        @foreach ($employers as $line)
                            <tr>
                                <td>{{ $line->label_ms }} / {{ $line->label_en }}</td>
                                <td class="amount">{{ $fmt($line->amount_sen) }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </td>
            <td style="width: 50%; vertical-align: top; padding-left: 6px;">
                <div class="box">
                    <div class="box-head">Terkumpul Tahun Semasa / YTD Summary</div>
                    <table class="lines-table">
                        <tr>
                            <td>Kasar / Gross YTD</td>
                            <td class="amount">{{ $fmt($ytdGrossSen) }}</td>
                        </tr>
                        <tr>
                            <td>KWSP Pekerja / EPF YTD</td>
                            <td class="amount">{{ $fmt($ytdEpfEmpSen) }}</td>
                        </tr>
                        <tr>
                            <td>PERKESO &amp; SIP / SOCSO &amp; EIS YTD</td>
                            <td class="amount">{{ $fmt($ytdSocsoEmpSen + $ytdEisEmpSen) }}</td>
                        </tr>
                        <tr>
                            <td>PCB / MTD YTD</td>
                            <td class="amount">{{ $fmt($ytdPcbSen) }}</td>
                        </tr>
                        <tr>
                            <td>Bersih / Net Pay YTD</td>
                            <td class="amount">{{ $fmt($ytdNetSen) }}</td>
                        </tr>
                        @if ($annualLeaveBalance !== null)
                            <tr>
                                <td>Baki Cuti Tahunan / Annual Leave Bal.</td>
                                <td class="amount">{{ number_format((float) $annualLeaveBalance, 1) }} hari/days</td>
                            </tr>
                        @endif
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Slip gaji ini dijana secara elektronik dan tidak memerlukan tandatangan. / This is a computer-generated payslip and does not require a signature.
    </div>
</div>
