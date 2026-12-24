@php $valid = $certificate && !$certificate->cancelled_at; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Certificate Check</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Arial, sans-serif; font-size: 15px; line-height: 1.6; color: #111; background: #f1f5f9; padding: 24px 16px; }
    main { max-width: 560px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; overflow-wrap: anywhere; }
    h1 { font-size: 20px; margin-bottom: 12px; color: {{ $valid ? '#047857' : '#b91c1c' }}; }
    dl { margin: 16px 0; }
    dt { font-size: 12px; color: #64748b; margin-top: 8px; }
    dd { font-weight: 700; }
    .text { white-space: pre-line; border-top: 1px solid #e2e8f0; padding-top: 16px; }
    .note { font-size: 13px; color: #475569; margin-top: 16px; }
</style>
</head>
<body>
<main>
    @if(!$certificate)
    <h1>Certificate not found</h1>
    <p>No certificate was issued with this code. Scan the QR code again, or ask the school.</p>
    @else
    <h1>{{ $valid ? 'This certificate is valid' : 'This certificate was cancelled' }}</h1>
    <p>{{ $valid ? "Issued by {$certificate->institution->name}." : "{$certificate->institution->name} cancelled it on {$certificate->cancelled_at->format('j F Y')}. It is not valid." }}</p>
    <dl>
        <dt>Certificate</dt><dd>{{ $certificate->title }}</dd>
        <dt>Serial no</dt><dd>{{ $certificate->serial }}</dd>
        @if($valid)
        <dt>Student</dt><dd>{{ $certificate->student_name }}</dd>
        <dt>Date of issue</dt><dd>{{ $certificate->issued_on->format('j F Y') }}</dd>
        @endif
    </dl>
    @if($valid)
    <p class="text">{{ $certificate->body }}</p>
    <p class="note">The paper must say exactly the same as this page.</p>
    @endif
    @endif
</main>
</body>
</html>
