<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Penyata Gaji / Payslip - {{ $item->staff_no }}</title>
    <style>
        @page { margin: 8mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1e293b; margin: 0; }
        @include('payroll.partials.payslip-styles')
    </style>
</head>
<body>
    @include('payroll.partials.payslip-sheet')
</body>
</html>
