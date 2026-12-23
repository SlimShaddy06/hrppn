<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('hrppn.payslip.document_title') }} - {{ $item->staff_no }} - {{ $run->period_label }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 20px 16px;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #edf0f7;
            color: #1e293b;
            font-size: 12px;
            line-height: 1.4;
        }
        .toolbar {
            max-width: 1060px;
            margin: 0 auto 14px;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #1e293b;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-primary {
            background: #14532d;
            border-color: #14532d;
            color: #ffffff;
        }
        .print-canvas {
            max-width: 1060px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 22px 26px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
        }
        @include('payroll.partials.payslip-styles')
        .org-title { font-size: 16px; }
        .org-sub { font-size: 11px; }
        .meta-table td { font-size: 11.5px; padding: 3px 0; }
        .lines-table th { font-size: 10.5px; padding: 7px 10px; }
        .lines-table td { font-size: 11.5px; padding: 7px 10px; }
        .line-title { font-size: 11.5px; }
        .line-sub { font-size: 10px; }
        .col-unit-val { font-size: 11px; }
        .total-row-earn td,
        .total-row-ded td { font-size: 12px; padding: 8px 10px; }
        .summary-table th { font-size: 10px; padding: 6px 9px; }
        .summary-table td { font-size: 11px; padding: 6px 9px; }
        .summary-ytd-bar td { font-size: 10px; padding: 5px 9px; }
        .net-card-label { font-size: 11px; }
        .net-card-amount { font-size: 28px; }
        .net-card-words { font-size: 11px; }
        .footer-table td { font-size: 10.5px; padding-top: 8px; }
        @media print {
            @page { size: A4 landscape; margin: 8mm 10mm; }
            body {
                background: #ffffff;
                padding: 0;
            }
            .toolbar { display: none !important; }
            .print-canvas {
                border: none;
                border-radius: 0;
                padding: 0;
                max-width: none;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('payroll.payslip.pdf', ['payrollItem' => $item, 'paper' => 'a4']) }}" class="btn">
            Muat Turun PDF
        </a>
        <button type="button" class="btn btn-primary" onclick="window.print()">
            {{ __('hrppn.payslip.print_button') }}
        </button>
        <button type="button" class="btn" onclick="window.close()">
            {{ __('hrppn.payslip.close_button') }}
        </button>
    </div>

    <div class="print-canvas">
        @include('payroll.partials.payslip-sheet')
    </div>
</body>
</html>
