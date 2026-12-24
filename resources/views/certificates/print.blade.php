@php $school = $certificate->institution; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $certificate->title }} {{ $certificate->serial }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Georgia, 'Times New Roman', serif; font-size: 16px; line-height: 1.8; color: #111; background: #fff; }
    .bar { padding: 12px; text-align: center; }
    .bar button { padding: 8px 20px; background: #1A365D; color: #fff; border: 0; border-radius: 8px; font-weight: 700; cursor: pointer; }
    .page { max-width: 720px; min-height: 255mm; margin: 0 auto; padding: 12mm; border: 3px double #1A365D; display: flex; flex-direction: column; }
    .head { text-align: center; line-height: 1.4; }
    .head img { height: 72px; margin-bottom: 6px; }
    .head h1 { font-size: 28px; color: #1A365D; overflow-wrap: anywhere; }
    .head p { font-size: 13px; color: #475569; }
    .meta { display: flex; justify-content: space-between; margin: 24px 0; font-size: 14px; }
    h2 { text-align: center; font-size: 22px; margin-bottom: 24px; text-decoration: underline; text-underline-offset: 6px; }
    .text { flex: 1; white-space: pre-line; overflow-wrap: anywhere; }
    .cancelled { color: #b91c1c; font-size: 24px; font-weight: 700; text-align: center; border: 3px solid #b91c1c; margin-bottom: 16px; }
    .foot { display: flex; justify-content: space-between; align-items: flex-end; font-size: 13px; line-height: 1.4; margin-top: 20mm; break-inside: avoid; }
    .foot svg { display: block; width: 28mm; height: 28mm; }
    .sign { border-top: 1px solid #111; width: 32%; text-align: center; padding-top: 4px; }
    @media print { .bar { display: none; } body { print-color-adjust: exact; -webkit-print-color-adjust: exact; } }
</style>
</head>
<body>
<div class="bar">@include('layouts._print-back')<button onclick="window.print()">Print or Save as PDF</button></div>
<section class="page">
    <div class="head">
        @if($school->logo)<img src="{{ asset('storage/' . $school->logo) }}" alt="">@endif
        <h1>{{ $school->name }}</h1>
        <p>{{ collect([$certificate->campus->name, $school->address, $school->city, $school->phone])->filter()->unique()->implode(', ') }}</p>
    </div>
    <div class="meta"><span>Serial no: <strong>{{ $certificate->serial }}</strong></span><span>Date: {{ $certificate->issued_on->format('j F Y') }}</span></div>
    @if($certificate->cancelled_at)<p class="cancelled">CANCELLED</p>@endif
    <h2>{{ $certificate->title }}</h2>
    <p class="text">{{ $certificate->body }}</p>
    <div class="foot">
        <div>{!! $certificate->qrCode() !!}Scan to check</div>
        <span class="sign">School stamp</span>
        <span class="sign">Principal</span>
    </div>
</section>
</body>
</html>
