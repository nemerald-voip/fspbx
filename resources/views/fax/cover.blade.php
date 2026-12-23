<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Fax cover sheet</title>
    <style>
        @page { margin: 0.6in 0.65in; }
        body {
            margin: 0;
            color: #000;
            font: 12pt/1.4 "DejaVu Sans", sans-serif;
            overflow-wrap: break-word;
        }
        .masthead {
            border-bottom: 3pt solid #000;
            padding-bottom: 12pt;
            min-height: 48pt;
        }
        h1 {
            float: left;
            margin: 0;
            font-size: 38pt;
            line-height: 1;
            letter-spacing: -2pt;
        }
        .label {
            font: bold 10pt/1.3 "DejaVu Sans", sans-serif;
            text-transform: uppercase;
            letter-spacing: 1.7pt;
        }
        h1 .label {
            margin-left: 12pt;
            vertical-align: middle;
        }
        .header, .value, .message {
            font-family: "{{ $font }}", "DejaVu Sans", sans-serif;
        }
        .header {
            margin-left: 210pt;
            text-align: right;
            padding-top: 5pt;
            font-size: 11pt;
        }
        .field {
            padding: 12pt 0;
            border-bottom: 1pt solid #000;
        }
        .field .label { float: left; padding-top: 4pt; }
        .value { margin-left: 78pt; font-size: 13pt; }
        h2 { margin: 22pt 0 10pt; page-break-after: avoid; }
        .message { min-height: 4.4in; }
        .footer {
            border-top: 1pt solid #000;
            padding-top: 10pt;
            margin-top: 20pt;
            font-size: 9pt;
            line-height: 1.35;
            page-break-inside: avoid;
        }
        .header, .message, .footer { white-space: pre-wrap; }
    </style>
</head>
<body>
    <div class="masthead">
        <h1>Fax<span class="label">Cover sheet</span></h1>
        @if ($header !== '')
            <div class="header">{{ $header }}</div>
        @endif
    </div>

    @if ($recipient !== '')
        <div class="field">
            <div class="label">To</div>
            <div class="value">{{ $recipient }}</div>
        </div>
    @endif
    @if ($callerIdNumber !== '')
        <div class="field">
            <div class="label">From</div>
            <div class="value">{{ $callerIdNumber }}</div>
        </div>
    @endif

    @if ($message !== '')
        <h2 class="label">Message</h2>
        <div class="message">{{ $message }}</div>
    @endif
    @if ($footer !== '')
        <div class="footer">{{ $footer }}</div>
    @endif
</body>
</html>
