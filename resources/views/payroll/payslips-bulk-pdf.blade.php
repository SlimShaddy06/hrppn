<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Penyata Gaji Pukal / Bulk Payslips - {{ $run->period_label }}</title>
    <style>
        @page { margin: 8mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1e293b; margin: 0; }
        .page-break { page-break-after: always; }
        @include('payroll.partials.payslip-styles')
    </style>
</head>
<body>
    @foreach ($sheets as $sheet)
        <div class="{{ ! $loop->last ? 'page-break' : '' }}">
            @include('payroll.partials.payslip-sheet', $sheet)
        </div>
    @endforeach
</body>
</html>
