@php
    $num = fn (int $sen): string => number_format($sen / 100, 2, '.', ',');
    $rm = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
    $locale = app()->getLocale();
    $lineTitle = fn (\App\Models\PayrollItemLine $line): string => $locale === 'en' ? $line->label_en : $line->label_ms;
    $orgContactParts = array_filter([
        filled($branch?->code) ? 'Kod Cawangan: '.$branch->code : null,
        filled($branch?->phone) ? 'Tel: '.$branch->phone : null,
        filled($branch?->email) ? 'Emel: '.$branch->email : null,
    ]);
    $epfSocsoDisplay = ($item->epf_no ?? $employee->epf_no ?? '-').' / '.($item->socso_no ?? $employee->socso_no ?? '-');
@endphp

<div class="sheet">
    {{-- Organisation Header --}}
    <table class="header-table">
        <tr>
            <td style="width: 64%; vertical-align: middle; padding-bottom: 8px;">
                <table class="brand-table">
                    <tr>
                        @if ($branchLogoDataUri)
                            <td style="width: 56px; vertical-align: middle; padding-right: 10px;">
                                <img src="{{ $branchLogoDataUri }}" alt="{{ $branch?->name ?? 'Peladang' }}" class="logo-circle" style="object-fit: contain;">
                            </td>
                        @endif
                        <td style="vertical-align: middle;">
                            <div class="org-title">{{ $branch?->name ?? 'PERTUBUHAN PELADANG NEGERI TERENGGANU (PPN)' }}</div>
                            @if (filled($branch?->address))
                                <div class="org-sub">{{ $branch->address }}</div>
                            @endif
                            @if (! empty($orgContactParts))
                                <div class="org-sub">{{ implode('  |  ', $orgContactParts) }}</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
            <td style="width: 36%; text-align: right; vertical-align: middle; padding-bottom: 8px;">
                <span class="badge-pill">PENYATA GAJI / PAYSLIP</span>
                <div class="period-line">Bulan Gaji: <strong>{{ $periodHeading }}</strong></div>
                <div class="confidential-text">SULIT &amp; PERSENDIRIAN / PRIVATE &amp; CONFIDENTIAL</div>
            </td>
        </tr>
    </table>

    {{-- 3-Column Employee & Payroll Metadata --}}
    <table class="info-grid-table">
        <tr>
            <td style="width: 35%;">
                <table class="meta-table">
                    <tr>
                        <td class="meta-label">Nama Pekerja</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val meta-val-upper">{{ $item->employee_name }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. Kad Pengenalan</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $fullIcNo }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">No. KWSP / PERKESO</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $epfSocsoDisplay }}</td>
                    </tr>
                </table>
            </td>
            <td style="width: 33%;">
                <table class="meta-table">
                    <tr>
                        <td class="meta-label">No. Pekerja</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $item->staff_no }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Jawatan</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $item->position_name ?? $employment->position?->localized_name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Unit / Bahagian</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $item->department_name ?? $employment->department?->localized_name ?? '-' }}</td>
                    </tr>
                </table>
            </td>
            <td style="width: 32%;">
                <table class="meta-table">
                    <tr>
                        <td class="meta-label">Tempoh Gaji</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $periodRange }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Tarikh Bayaran</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $run->pay_date->format('d/m/Y') }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">Nama &amp; Akaun Bank</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $bankDisplay }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Earnings & Deductions Side by Side --}}
    <table class="columns-table">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 7px;">
                <div class="card-box">
                    <table class="lines-table">
                        <thead>
                            <tr>
                                <th>PENDAPATAN (EARNINGS)</th>
                                <th class="col-unit">KADAR / UNIT</th>
                                <th class="col-amt">AMAUN (RM)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($earnings as $line)
                                @php $meta = $lineDetails[$line->getKey()] ?? ['subtitle' => null, 'unit' => 'Tetap']; @endphp
                                <tr>
                                    <td>
                                        <div class="line-title">{{ $lineTitle($line) }}</div>
                                        @if (! empty($meta['subtitle']))
                                            <div class="line-sub">{{ $meta['subtitle'] }}</div>
                                        @endif
                                    </td>
                                    <td class="col-unit-val">{{ $meta['unit'] }}</td>
                                    <td class="col-amt-val">{{ $num($line->amount_sen) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" style="text-align: center; color: #94a3b8;">-</td>
                                </tr>
                            @endforelse
                            <tr class="total-row-earn">
                                <td colspan="2">JUMLAH PENDAPATAN KASAR (GROSS PAY)</td>
                                <td class="col-amt-val" style="color: #14532d;">{{ $num($item->gross_salary_sen) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </td>

            <td style="width: 50%; vertical-align: top; padding-left: 7px;">
                <div class="card-box">
                    <table class="lines-table">
                        <thead>
                            <tr>
                                <th>POTONGAN (DEDUCTIONS)</th>
                                <th class="col-unit">RUJUKAN</th>
                                <th class="col-amt">AMAUN (RM)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($deductions as $line)
                                @php $meta = $lineDetails[$line->getKey()] ?? ['subtitle' => null, 'unit' => 'Tetap']; @endphp
                                <tr>
                                    <td>
                                        <div class="line-title">{{ $lineTitle($line) }}</div>
                                        @if (! empty($meta['subtitle']))
                                            <div class="line-sub">{{ $meta['subtitle'] }}</div>
                                        @endif
                                    </td>
                                    <td class="col-unit-val">{{ $meta['unit'] }}</td>
                                    <td class="col-amt-val">{{ $num($line->amount_sen) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" style="text-align: center; color: #94a3b8;">-</td>
                                </tr>
                            @endforelse
                            <tr class="total-row-ded">
                                <td colspan="2">JUMLAH POTONGAN (TOTAL DEDUCTIONS)</td>
                                <td class="col-amt-val" style="color: #dc2626;">{{ $num($item->total_deductions_sen) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    {{-- Bottom Section: Employer Contributions + Leave Balance on Left, Solid Green Net Pay Card on Right --}}
    <table class="bottom-grid-table">
        <tr>
            <td style="width: 56%; vertical-align: top; padding-right: 9px;">
                <table class="summary-table">
                    <thead>
                        <tr>
                            <th>RINGKASAN CARUMAN MAJIKAN &amp; REKOD CUTI</th>
                            <th class="num">BULAN INI<br>(RM)</th>
                            <th class="num">TERKUMPUL YTD<br>(RM)</th>
                            <th class="leave-col">BAKI CUTI<br>TAHUNAN</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>KWSP Majikan</td>
                            <td class="num">{{ $num($item->epf_employer_sen) }}</td>
                            <td class="num">{{ $num($ytdEpfEmployerSen) }}</td>
                            <td class="leave-col">
                                Kelayakan: {{ $annualLeaveEntitled !== null ? number_format((float) $annualLeaveEntitled, 1).' Hari' : '-' }}
                            </td>
                        </tr>
                        <tr>
                            <td>PERKESO Majikan</td>
                            <td class="num">{{ $num($item->socso_employer_sen) }}</td>
                            <td class="num">{{ $num($ytdSocsoEmployerSen) }}</td>
                            <td class="leave-col">
                                Diambil: {{ $annualLeaveUsed !== null ? number_format((float) $annualLeaveUsed, 1).' Hari' : '-' }}
                            </td>
                        </tr>
                        <tr>
                            <td>SIP / EIS Majikan</td>
                            <td class="num">{{ $num($item->eis_employer_sen) }}</td>
                            <td class="num">{{ $num($ytdEisEmployerSen) }}</td>
                            <td class="leave-col" style="font-weight: bold; color: #0f172a;">
                                Baki: {{ $annualLeaveBalance !== null ? number_format((float) $annualLeaveBalance, 1).' Hari' : '-' }}
                            </td>
                        </tr>
                        <tr class="summary-ytd-bar">
                            <td colspan="4">
                                <strong>Terkumpul YTD:</strong>
                                Kasar {{ $rm($ytdGrossSen) }}
                                &nbsp;|&nbsp; KWSP Pekerja {{ $rm($ytdEpfEmpSen) }}
                                &nbsp;|&nbsp; PCB {{ $rm($ytdPcbSen) }}
                                &nbsp;|&nbsp; Bersih {{ $rm($ytdNetSen) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </td>

            <td style="width: 44%; vertical-align: top; padding-left: 9px;">
                <table class="net-card">
                    <tr>
                        <td>
                            <div class="net-card-label">GAJI BERSIH DIBAYAR (NET PAY)</div>
                            <div class="net-card-amount">{{ $rm($item->net_salary_sen) }}</div>
                            <div class="net-card-words">{{ $netInWordsMs }}</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Footer --}}
    <table class="footer-table">
        <tr>
            <td style="width: 65%; text-align: left;">
                Dokumen ini dijana secara berkomputer oleh Sistem Pengurusan Sumber Manusia (HRMS). Tandatangan tidak diperlukan.
            </td>
            <td style="width: 35%; text-align: right;">
                Dicetak pada: {{ $printedAt }} | Rujukan: {{ $payslipRef }}
            </td>
        </tr>
    </table>
</div>
