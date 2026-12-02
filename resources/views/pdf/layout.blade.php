<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            size: {{ $paper ?? 'A4' }} {{ $orientation ?? 'portrait' }};
            margin: {{ $pageMargins ?? '1in 1in 0.5in 1.25in' }};
        }

        * { box-sizing: border-box; }
        body {
            color: #111;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8pt;
            line-height: 1.15;
        }
        .appendix { position: absolute; top: -0.75in; right: 0; font-size: 8pt; }
        .form-title { margin: 0 0 12pt; text-align: center; font-size: 12pt; font-weight: bold; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 0.5pt solid #222; padding: 3pt; vertical-align: middle; }
        th { font-weight: bold; text-align: center; }
        .no-border, .no-border td, .no-border th { border: 0; }
        .field-label { font-weight: bold; }
        .signature-line { border-bottom: 0.6pt solid #111; height: 24pt; }
        .signature-caption { text-align: center; font-size: 7pt; }
        .page-number { margin-top: 5pt; text-align: right; font-size: 7pt; }
        .watermark {
            position: fixed;
            top: 42%;
            left: 10%;
            width: 80%;
            color: rgba(130, 130, 130, 0.25);
            font-size: 34pt;
            font-weight: bold;
            text-align: center;
            transform: rotate(-35deg);
            z-index: -1000;
        }
        .checkbox { display: inline-block; width: 8pt; height: 8pt; border: 0.7pt solid #111; }
        .small { font-size: 7pt; }
        .tight th, .tight td { padding: 2pt 1.5pt; }
        .slc { font-size: 6.6pt; }
        .slc th, .slc td { padding: 2pt 1pt; }
        .slc th { font-size: 7.2pt; }
        .rsmi { font-size: 6pt; line-height: 1; }
        .rsmi th, .rsmi td { padding: 1pt; }
        .rsmi .signature-line { height: 16pt; }
        .rsmi .signature-caption { font-size: 5.5pt; }
        .rpc-form { font-size: 6pt; line-height: 1; }
        .rpc-form p { margin: 2pt 0; }
        .rpc-form .signature-line { height: 12pt; }
        .rpc-form .signature-caption { font-size: 5pt; }
        .rpc { font-size: 6pt; line-height: 1; }
        .rpc th, .rpc td { padding: 1pt; }
    </style>
</head>
<body>
    <div class="appendix">Appendix {{ $appendix }}</div>
    <h1 class="form-title">{{ $title }}</h1>
    @yield('content')
</body>
</html>
