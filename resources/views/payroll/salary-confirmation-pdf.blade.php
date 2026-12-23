@php
    $fmt = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Penyata Pengesahan Gaji - {{ $employment->staff_no }}</title>
    <style>
        @page { margin: 18mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; line-height: 1.55; margin: 0; }
        .header { width: 100%; border-bottom: 2px solid #15803d; padding-bottom: 10px; margin-bottom: 20px; }
        .org { font-size: 14px; font-weight: bold; color: #15803d; }
        .sub { font-size: 9.5px; color: #475569; }
        .title { text-align: center; font-size: 13px; font-weight: bold; text-decoration: underline; margin: 18px 0; }
        .tbl { width: 100%; border-collapse: collapse; margin: 14px 0; }
        .tbl td { padding: 6px 8px; border: 1px solid #cbd5e1; }
        .sig { margin-top: 36px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="org">{{ $branch->name }} ({{ $branch->code }})</div>
                <div class="sub">Pertubuhan Peladang Negeri Terengganu (PPN)</div>
                @if ($branch->address)
                    <div class="sub">{{ $branch->address }}</div>
                @endif
            </td>
            <td style="text-align: right; vertical-align: top;">
                <div class="sub">Tarikh / Date: {{ $issuedAt->format('d/m/Y') }}</div>
            </td>
        </tr>
    </table>

    <div class="title">PENYATA PENGESAHAN JAWATAN &amp; GAJI / EMPLOYMENT &amp; SALARY CONFIRMATION</div>

    <p>
        Kepada Sesiapa Yang Berkenaan / <em>To Whom It May Concern</em>,
    </p>
    <p>
        Dengan ini disahkan bahawa maklumat perkhidmatan dan pendapatan kakitangan berikut adalah benar berdasarkan rekod rasmi organisasi kami:<br>
        <em>This is to certify that the employment and salary particulars of the following staff member are true and accurate according to our official records:</em>
    </p>

    <table class="tbl">
        <tr>
            <td style="width: 40%;">Nama Penuh / Full Name</td>
            <td><strong>{{ $employee->full_name }}</strong></td>
        </tr>
        <tr>
            <td>No. Kad Pengenalan / IC No.</td>
            <td>{{ $employee->ic_no ?? '-' }}</td>
        </tr>
        <tr>
            <td>No. Staf / Staff No.</td>
            <td>{{ $employment->staff_no }}</td>
        </tr>
        <tr>
            <td>Jawatan &amp; Jabatan / Position &amp; Dept.</td>
            <td>{{ $employment->position?->localized_name ?? '-' }} ({{ $employment->department?->localized_name ?? '-' }})</td>
        </tr>
        <tr>
            <td>Taraf Jawatan / Employment Type</td>
            <td>{{ $employment->employmentType?->localized_name ?? '-' }}</td>
        </tr>
        <tr>
            <td>Tarikh Lantikan / Date Joined</td>
            <td>{{ $employment->joined_at->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td>Gaji Pokok Semasa / Current Basic Salary</td>
            <td>
                <strong>{{ $fmt($employment->current_basic_salary_sen) }}</strong><br>
                <span style="font-size: 9px; color: #475569;">({{ $salaryInWordsMs }} / {{ $salaryInWordsEn }})</span>
            </td>
        </tr>
    </table>

    <p>
        Penyata ini dikeluarkan atas permohonan kakitangan bagi tujuan urusan rasmi / pembiayaan bank.<br>
        <em>This confirmation is issued upon the employee's request for official / bank financing purposes.</em>
    </p>

    <div class="sig">
        Yang benar / <em>Yours faithfully</em>,<br><br><br>
        ____________________________________<br>
        <strong>Pentadbir Sumber Manusia / HR Administrator</strong><br>
        {{ $branch->name }}
    </div>
</body>
</html>
