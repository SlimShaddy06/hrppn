<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $referenceNo }}</title>
    <style>
        @page { margin: 20mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; line-height: 1.6; margin: 0; }
        .letterhead { border-bottom: 2px solid #15803d; padding-bottom: 10px; margin-bottom: 18px; }
        .org-name { font-size: 14px; font-weight: bold; color: #15803d; }
        .org-sub { font-size: 9.5px; color: #475569; }
        .ref-row { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 10px; }
        .subject { font-size: 12px; font-weight: bold; text-decoration: underline; margin-bottom: 14px; text-transform: uppercase; }
        .body { font-size: 11px; text-align: justify; }
        .footer { margin-top: 36px; font-size: 10.5px; }
    </style>
</head>
<body>
    <div class="letterhead">
        <div class="org-name">{{ $branch->name }} ({{ $branch->code }})</div>
        <div class="org-sub">Pertubuhan Peladang Negeri Terengganu (PPN)</div>
        @if ($branch->address)
            <div class="org-sub">{{ $branch->address }}</div>
        @endif
        @if ($branch->phone || $branch->email)
            <div class="org-sub">{{ $branch->phone ?? '' }} {{ $branch->email ? '• '.$branch->email : '' }}</div>
        @endif
    </div>

    <table class="ref-row">
        <tr>
            <td><strong>Ruj. Kami / Our Ref:</strong> {{ $referenceNo }}</td>
            <td style="text-align: right;"><strong>Tarikh / Date:</strong> {{ $issuedDate->format('d/m/Y') }}</td>
        </tr>
    </table>

    <div class="subject">{{ $subject }}</div>

    <div class="body">
        {!! $bodyHtml !!}
    </div>

    <div class="footer">
        <p>{{ $locale === 'en' ? 'Yours faithfully,' : 'Sekian, terima kasih.' }}</p>
        <br><br>
        ____________________________________<br>
        <strong>{{ $locale === 'en' ? 'Human Resources Management' : 'Pengurusan Sumber Manusia' }}</strong><br>
        {{ $branch->name }}
    </div>
</body>
</html>
