@php
    $fmt = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Borang E {{ $year }} - {{ $branch->code }}</title>
    <style>
        @page { margin: 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; margin: 0; }
        .header { border-bottom: 2px solid #15803d; padding-bottom: 10px; margin-bottom: 14px; }
        .title { font-size: 14px; font-weight: bold; color: #15803d; }
        .sub { font-size: 9.5px; color: #475569; margin-top: 3px; }
        .tbl { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .tbl td, .tbl th { border: 1px solid #cbd5e1; padding: 7px 10px; }
        .amount { text-align: right; font-weight: bold; }
        .highlight td { background: #ecfdf5; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">RINGKASAN PENYATA MAJIKAN (BORANG E / FORM E SUMMARY) — {{ $year }}</div>
        <div class="sub">{{ $branch->name }} ({{ $branch->code }}) • No. Majikan LHDN (E): {{ $branch->lhdn_employer_no ?? '-' }}</div>
    </div>

    <table class="tbl">
        <tr>
            <td>Bilangan Pekerja Dibayar / Employees Paid</td>
            <td class="amount">{{ $employee_count }}</td>
        </tr>
        <tr class="highlight">
            <td>Jumlah Saraan Kasar / Total Gross Remuneration</td>
            <td class="amount">{{ $fmt($total_gross_sen) }}</td>
        </tr>
        <tr>
            <td>Jumlah KWSP Pekerja / Total Employee EPF</td>
            <td class="amount">{{ $fmt($total_epf_employee_sen) }}</td>
        </tr>
        <tr>
            <td>Jumlah KWSP Majikan / Total Employer EPF</td>
            <td class="amount">{{ $fmt($total_epf_employer_sen) }}</td>
        </tr>
        <tr>
            <td>Jumlah PERKESO (Pekerja + Majikan) / Total SOCSO</td>
            <td class="amount">{{ $fmt($total_socso_sen) }}</td>
        </tr>
        <tr>
            <td>Jumlah SIP / Total EIS</td>
            <td class="amount">{{ $fmt($total_eis_sen) }}</td>
        </tr>
        <tr>
            <td>Jumlah Potongan Cukai (PCB) / Total PCB Deducted</td>
            <td class="amount">{{ $fmt($total_pcb_sen) }}</td>
        </tr>
        <tr>
            <td>Jumlah Zakat / Total Zakat</td>
            <td class="amount">{{ $fmt($total_zakat_sen) }}</td>
        </tr>
        <tr class="highlight">
            <td>Jumlah Gaji Bersih Dibayar / Total Net Salary Paid</td>
            <td class="amount">{{ $fmt($total_net_sen) }}</td>
        </tr>
    </table>
</body>
</html>
