<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Slip Gaji Pukal / Bulk Payslips - {{ $run->period_label }}</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; margin: 0; }
        .page-break { page-break-after: always; }
        .sheet { width: 100%; }
        .header-table { width: 100%; border-collapse: collapse; border-bottom: 2px solid #15803d; padding-bottom: 8px; margin-bottom: 10px; }
        .brand-table { border-collapse: collapse; }
        .org-title { font-size: 13px; font-weight: bold; color: #15803d; }
        .org-sub { font-size: 9px; color: #64748b; }
        .badge { display: inline-block; background: #15803d; color: #ffffff; font-weight: bold; font-size: 9px; padding: 3px 8px; }
        .period { font-size: 11px; font-weight: bold; color: #0f172a; margin-top: 4px; }
        .info-grid-table { width: 100%; border-collapse: collapse; background: #f8fafc; border: 1px solid #cbd5e1; margin-bottom: 10px; }
        .info-grid-table > tbody > tr > td { padding: 8px; }
        .meta-table { width: 100%; border-collapse: collapse; }
        .meta-table td { padding: 2px 0; }
        .meta-label { color: #64748b; width: 45%; font-size: 9px; }
        .meta-val { font-weight: bold; color: #0f172a; font-size: 9.5px; }
        .columns-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .box { border: 1px solid #cbd5e1; }
        .box-head { background: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 5px 8px; font-weight: bold; color: #0f172a; font-size: 9px; text-transform: uppercase; }
        .lines-table { width: 100%; border-collapse: collapse; }
        .lines-table td { padding: 4px 8px; border-bottom: 1px solid #f1f5f9; font-size: 9.5px; }
        .box-total td { background: #f8fafc; border-top: 1px solid #cbd5e1; font-weight: bold; color: #0f172a; }
        .amount { text-align: right; white-space: nowrap; font-weight: bold; }
        .net-box { width: 100%; border-collapse: collapse; background: #15803d; color: #ffffff; margin-bottom: 10px; }
        .net-box td { padding: 9px 12px; }
        .net-title { font-size: 10px; font-weight: bold; }
        .net-words { font-size: 8.5px; margin-top: 2px; color: #dcfce7; }
        .net-words-sub { font-size: 8px; color: #bbf7d0; }
        .net-amount { font-size: 16px; font-weight: bold; }
        .footer-note { border-top: 1px dashed #cbd5e1; padding-top: 6px; font-size: 8.5px; color: #64748b; text-align: center; }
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
