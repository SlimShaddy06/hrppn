@php
    $fmt = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
    $emp = $employment->employee;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Borang EA {{ $year }} - {{ $employment->staff_no }}</title>
    <style>
        @page { margin: 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #0f172a; margin: 0; }
        .header { width: 100%; border-bottom: 2px solid #15803d; padding-bottom: 10px; margin-bottom: 14px; }
        .title { font-size: 14px; font-weight: bold; color: #15803d; }
        .sub { font-size: 9.5px; color: #475569; }
        .section-head { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px 10px; font-weight: bold; font-size: 10px; text-transform: uppercase; margin-top: 12px; }
        .tbl { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .tbl td, .tbl th { border: 1px solid #cbd5e1; padding: 6px 10px; }
        .amount { text-align: right; font-weight: bold; white-space: nowrap; }
        .total-row td { background: #ecfdf5; font-weight: bold; }
        .note { font-size: 9px; color: #64748b; margin-top: 16px; text-align: center; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="title">PENYATA SARAAN DARIPADA PENGGAJIAN (BORANG EA / EA FORM)</div>
                <div class="sub">Akta Cukai Pendapatan 1967 / Income Tax Act 1967 — Tahun Taksiran / Year {{ $year }}</div>
                <div class="sub">{{ $branch->name }} ({{ $branch->code }}) • No. Majikan LHDN (E): {{ $branch->lhdn_employer_no ?? '-' }}</div>
            </td>
            <td style="text-align: right; vertical-align: top;">
                <strong>C.P.8A (Pin. {{ $year }})</strong>
            </td>
        </tr>
    </table>

    <div class="section-head">A. Butiran Pekerja / Employee Particulars</div>
    <table class="tbl">
        <tr>
            <td style="width: 28%;">Nama Penuh / Full Name</td>
            <td style="width: 22%;"><strong>{{ $emp->full_name }}</strong></td>
            <td style="width: 28%;">No. Staf / Staff No.</td>
            <td style="width: 22%;"><strong>{{ $employment->staff_no }}</strong></td>
        </tr>
        <tr>
            <td>No. KP / IC No.</td>
            <td>{{ $emp->ic_no ?? '-' }}</td>
            <td>No. Cukai / Tax Ref. No.</td>
            <td>{{ $emp->income_tax_no ?? '-' }}</td>
        </tr>
        <tr>
            <td>Jawatan / Position</td>
            <td>{{ $employment->position?->localized_name ?? '-' }}</td>
            <td>No. KWSP / EPF No.</td>
            <td>{{ $emp->epf_no ?? '-' }}</td>
        </tr>
    </table>

    <div class="section-head">B. Pendapatan Penggajian / Employment Income ({{ $months_paid }} bulan / months)</div>
    <table class="tbl">
        <tr>
            <td>1. Gaji Pokok / Basic Salary</td>
            <td class="amount">{{ $fmt($basic_sen) }}</td>
        </tr>
        <tr>
            <td>2. Elaun &amp; Manfaat / Allowances &amp; Benefits</td>
            <td class="amount">{{ $fmt($allowances_sen) }}</td>
        </tr>
        <tr>
            <td>3. Kerja Lebih Masa / Overtime Pay</td>
            <td class="amount">{{ $fmt($overtime_sen) }}</td>
        </tr>
        <tr class="total-row">
            <td>JUMLAH PENDAPATAN KASAR / TOTAL GROSS REMUNERATION</td>
            <td class="amount">{{ $fmt($gross_sen) }}</td>
        </tr>
    </table>

    <div class="section-head">C. Potongan Berkanun &amp; Cukai / Statutory Deductions &amp; Tax</div>
    <table class="tbl">
        <tr>
            <td>1. Potongan Cukai Berjadual (PCB) / Monthly Tax Deduction</td>
            <td class="amount">{{ $fmt($pcb_sen) }}</td>
        </tr>
        <tr>
            <td>2. Caruman KWSP (Pekerja) / Employee EPF Contribution</td>
            <td class="amount">{{ $fmt($epf_employee_sen) }}</td>
        </tr>
        <tr>
            <td>3. Caruman PERKESO &amp; SIP (Pekerja) / Employee SOCSO &amp; EIS</td>
            <td class="amount">{{ $fmt($socso_employee_sen + $eis_employee_sen) }}</td>
        </tr>
        <tr>
            <td>4. Potongan Zakat / Zakat Deduction</td>
            <td class="amount">{{ $fmt($zakat_sen) }}</td>
        </tr>
    </table>

    <p class="note">
        Dokumen ini dijana secara elektronik melalui sistem HRMS. / This statement is computer-generated via HRMS.
    </p>
</body>
</html>
