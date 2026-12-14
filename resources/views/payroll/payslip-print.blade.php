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
            padding: 24px 16px;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #edf0f7;
            color: #343a40;
            font-size: 13px;
            line-height: 1.45;
        }
        .toolbar {
            max-width: 820px;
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
            border: 1px solid #dfe4f1;
            background: #ffffff;
            color: #343a40;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-primary {
            background: #0665d0;
            border-color: #0665d0;
            color: #ffffff;
        }
        .sheet {
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #dfe4f1;
            border-radius: 6px;
            padding: 28px 32px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            border-bottom: 2px solid #092963;
            padding-bottom: 16px;
            margin-bottom: 18px;
        }
        .org-wrap {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .org-logo {
            height: 52px;
            width: 52px;
            object-fit: contain;
            border-radius: 4px;
        }
        .org-title {
            font-size: 17px;
            font-weight: 800;
            color: #092963;
            margin: 0;
        }
        .org-sub {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }
        .doc-meta {
            text-align: right;
        }
        .doc-badge {
            display: inline-block;
            background: #0665d0;
            color: #ffffff;
            font-weight: 700;
            font-size: 12px;
            padding: 4px 10px;
            border-radius: 4px;
            letter-spacing: 0.04em;
        }
        .doc-period {
            font-size: 14px;
            font-weight: 700;
            color: #092963;
            margin-top: 6px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px 24px;
            background: #f8f9fc;
            border: 1px solid #dfe4f1;
            border-radius: 6px;
            padding: 14px 16px;
            margin-bottom: 18px;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
        }
        .info-table td {
            padding: 3px 0;
            vertical-align: top;
        }
        .info-label {
            color: #64748b;
            width: 44%;
            font-size: 12px;
        }
        .info-val {
            font-weight: 600;
            color: #1e293b;
        }
        .two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 18px;
        }
        .panel {
            border: 1px solid #dfe4f1;
            border-radius: 6px;
            overflow: hidden;
        }
        .panel-head {
            background: #f8f9fc;
            border-bottom: 1px solid #dfe4f1;
            padding: 8px 12px;
            font-weight: 700;
            color: #092963;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .lines-table {
            width: 100%;
            border-collapse: collapse;
        }
        .lines-table td {
            padding: 7px 12px;
            border-bottom: 1px solid #eef2f7;
        }
        .lines-table tr:last-child td {
            border-bottom: none;
        }
        .amount {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            font-weight: 600;
        }
        .panel-foot {
            background: #f8f9fc;
            border-top: 1px solid #dfe4f1;
            padding: 8px 12px;
            display: flex;
            justify-content: space-between;
            font-weight: 700;
            color: #092963;
        }
        .net-banner {
            background: #092963;
            color: #ffffff;
            border-radius: 6px;
            padding: 14px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
        }
        .net-label {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.04em;
        }
        .net-value {
            font-size: 22px;
            font-weight: 800;
            font-variant-numeric: tabular-nums;
        }
        .sub-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 16px;
        }
        .footer-note {
            border-top: 1px dashed #cbd5e1;
            padding-top: 12px;
            font-size: 11px;
            color: #64748b;
            text-align: center;
        }
        @media print {
            @page { size: A4; margin: 12mm; }
            body {
                background: #ffffff;
                padding: 0;
            }
            .toolbar { display: none !important; }
            .sheet {
                border: none;
                padding: 0;
                max-width: none;
            }
        }
    </style>
</head>
<body>
    @php
        $locale = app()->getLocale();
        $fmt = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
        $labelFor = fn (\App\Models\PayrollItemLine $line): string => $locale === 'en' ? $line->label_en : $line->label_ms;
    @endphp

    <div class="toolbar">
        <button type="button" class="btn btn-primary" onclick="window.print()">
            {{ __('hrppn.payslip.print_button') }}
        </button>
        <button type="button" class="btn" onclick="window.close()">
            {{ __('hrppn.payslip.close_button') }}
        </button>
    </div>

    <div class="sheet">
        <div class="header">
            <div class="org-wrap">
                @if ($branch && $branch->getFilamentAvatarUrl())
                    <img src="{{ $branch->getFilamentAvatarUrl() }}" alt="{{ $branch->name }}" class="org-logo">
                @endif
                <div>
                    <h1 class="org-title">{{ $branch ? "{$branch->code} — {$branch->name}" : __('hrppn.app.name') }}</h1>
                    <div class="org-sub">{{ __('hrppn.app.full_name') }}</div>
                    @if ($branch?->address)
                        <div class="org-sub">{{ $branch->address }}</div>
                    @endif
                </div>
            </div>
            <div class="doc-meta">
                <span class="doc-badge">{{ __('hrppn.payslip.document_title') }}</span>
                <div class="doc-period">{{ $run->period_label }}</div>
                <div class="org-sub">{{ __('hrppn.payslip.status') }}: {{ $run->status->getLabel() }}</div>
            </div>
        </div>

        <div class="info-grid">
            <table class="info-table">
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.staff_no') }}</td>
                    <td class="info-val">{{ $item->staff_no }}</td>
                </tr>
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.name') }}</td>
                    <td class="info-val">{{ $item->employee_name }}</td>
                </tr>
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.ic_no') }}</td>
                    <td class="info-val">{{ $item->ic_no_masked ?? $employee->masked_ic }}</td>
                </tr>
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.department') }}</td>
                    <td class="info-val">{{ $item->department_name ?? $employment->department?->localized_name ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.position') }}</td>
                    <td class="info-val">{{ $item->position_name ?? $employment->position?->localized_name ?? '-' }}</td>
                </tr>
            </table>
            <table class="info-table">
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.bank_name') }}</td>
                    <td class="info-val">{{ $item->bank_name ?? $employee->bank_name ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.bank_account') }}</td>
                    <td class="info-val">{{ $item->bank_account_no_masked ?? $employee->masked_bank_account }}</td>
                </tr>
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.epf_no') }}</td>
                    <td class="info-val">{{ $item->epf_no ?? $employee->epf_no ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.socso_no') }}</td>
                    <td class="info-val">{{ $item->socso_no ?? $employee->socso_no ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="info-label">{{ __('hrppn.payslip.tax_no') }}</td>
                    <td class="info-val">{{ $item->income_tax_no ?? $employee->income_tax_no ?? '-' }}</td>
                </tr>
            </table>
        </div>

        <div class="two-col">
            <div class="panel">
                <div class="panel-head">{{ __('hrppn.payslip.earnings') }}</div>
                <table class="lines-table">
                    @foreach ($earnings as $line)
                        <tr>
                            <td>{{ $labelFor($line) }}</td>
                            <td class="amount">{{ $fmt($line->amount_sen) }}</td>
                        </tr>
                    @endforeach
                </table>
                <div class="panel-foot">
                    <span>{{ __('hrppn.payslip.gross_pay') }}</span>
                    <span class="amount">{{ $fmt($item->gross_salary_sen) }}</span>
                </div>
            </div>

            <div class="panel">
                <div class="panel-head">{{ __('hrppn.payslip.deductions') }}</div>
                <table class="lines-table">
                    @foreach ($deductions as $line)
                        <tr>
                            <td>{{ $labelFor($line) }}</td>
                            <td class="amount">{{ $fmt($line->amount_sen) }}</td>
                        </tr>
                    @endforeach
                </table>
                <div class="panel-foot">
                    <span>{{ __('hrppn.payslip.total_deductions') }}</span>
                    <span class="amount">{{ $fmt($item->total_deductions_sen) }}</span>
                </div>
            </div>
        </div>

        <div class="net-banner">
            <span class="net-label">{{ __('hrppn.payslip.net_pay') }}</span>
            <span class="net-value">{{ $fmt($item->net_salary_sen) }}</span>
        </div>

        <div class="sub-grid">
            <div class="panel">
                <div class="panel-head">{{ __('hrppn.payslip.employer_contributions') }}</div>
                <table class="lines-table">
                    @foreach ($employers as $line)
                        <tr>
                            <td>{{ $labelFor($line) }}</td>
                            <td class="amount">{{ $fmt($line->amount_sen) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>

            <div class="panel">
                <div class="panel-head">{{ __('hrppn.payslip.ytd_summary') }}</div>
                <table class="lines-table">
                    <tr>
                        <td>{{ __('hrppn.payslip.ytd_gross') }}</td>
                        <td class="amount">{{ $fmt($ytdGrossSen) }}</td>
                    </tr>
                    <tr>
                        <td>{{ __('hrppn.payslip.ytd_epf_emp') }}</td>
                        <td class="amount">{{ $fmt($ytdEpfEmpSen) }}</td>
                    </tr>
                    <tr>
                        <td>{{ __('hrppn.payslip.ytd_pcb') }}</td>
                        <td class="amount">{{ $fmt($ytdPcbSen) }}</td>
                    </tr>
                    <tr>
                        <td>{{ __('hrppn.payslip.ytd_net') }}</td>
                        <td class="amount">{{ $fmt($ytdNetSen) }}</td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="footer-note">
            {{ __('hrppn.payslip.computer_generated_note') }}
        </div>
    </div>
</body>
</html>
