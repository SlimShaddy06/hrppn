@php
    $fmt = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Senarai Bayaran Gaji - {{ $run->period_label }}</title>
    <style>
        @page { margin: 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #0f172a; margin: 0; }
        .header { border-bottom: 2px solid #15803d; padding-bottom: 8px; margin-bottom: 12px; }
        .title { font-size: 13px; font-weight: bold; color: #15803d; }
        .sub { font-size: 9px; color: #475569; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
        th { background: #f1f5f9; font-size: 9px; text-transform: uppercase; }
        .amount { text-align: right; font-weight: bold; white-space: nowrap; }
        .total-row td { background: #ecfdf5; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">SENARAI BAYARAN GAJI / SALARY PAYMENT LIST — {{ $run->period_label }}</div>
        <div class="sub">{{ $branch->name }} ({{ $branch->code }}) • Status: {{ $run->status->getLabel() }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>No. Staf</th>
                <th>Nama Staf / Staff Name</th>
                <th>No. KP / IC No.</th>
                <th>Bank</th>
                <th>No. Akaun / Account No.</th>
                <th class="amount">Gaji Bersih / Net Pay</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $item->staff_no }}</td>
                    <td>{{ $item->employee_name }}</td>
                    <td>{{ $item->employee->ic_no ?? $item->ic_no_masked ?? '-' }}</td>
                    <td>{{ $item->bank_name ?? $item->employee->bank_name ?? '-' }}</td>
                    <td>{{ $item->employee->bank_account_no ?? $item->bank_account_no_masked ?? '-' }}</td>
                    <td class="amount">{{ $fmt($item->net_salary_sen) }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="6" style="text-align: right;">JUMLAH KESELURUHAN / TOTAL NET PAY</td>
                <td class="amount">{{ $fmt((int) $items->sum('net_salary_sen')) }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
