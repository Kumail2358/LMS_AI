<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payslip {{ $slip->user->name }} {{ $slip->month->format('F Y') }}</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Arial, sans-serif; font-size: 13px; color: #000; background: #fff; }
    .page { max-width: 620px; margin: 0 auto; padding: 24px; }
    button { margin-bottom: 16px; padding: 8px 20px; background: #1A365D; color: #fff; border: 0; border-radius: 8px; font-weight: 700; cursor: pointer; }
    h1 { font-size: 18px; text-align: center; }
    .sub { text-align: center; margin: 4px 0 16px; }
    .who { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    .who td { padding: 6px 8px; border: 1px solid #000; overflow-wrap: anywhere; }
    .who td:first-child { width: 35%; }
    .foot { margin-top: 16px; font-size: 11px; }
    @media print { button { display: none; } }
</style>
</head>
<body>
<div class="page">
    @include('layouts._print-back')<button onclick="window.print()">Print Payslip</button>
    <h1>{{ $slip->institution->name }}</h1>
    <p class="sub"><strong>Payslip, {{ $slip->month->format('F Y') }}{{ $slip->status === 'draft' ? ' (draft)' : '' }}</strong></p>
    <table class="who">
        <tr><td>Name</td><td>{{ $slip->user->name }}</td></tr>
        <tr><td>Role</td><td>{{ $slip->user->role?->name }}</td></tr>
        @if($slip->user->teacher)<tr><td>Employee ID</td><td>{{ $slip->user->teacher->employee_id }}</td></tr>@endif
        @if($slip->user->campus)<tr><td>Campus</td><td>{{ $slip->user->campus->name }}</td></tr>@endif
        <tr><td>Paid by</td><td>{{ $slip->account ? "Bank account {$slip->account}" : 'Cash' }}</td></tr>
        <tr><td>Paid on</td><td>{{ $slip->paid_on?->format('d M Y') ?? 'Not paid yet' }}</td></tr>
    </table>
    <x-payslip-lines :slip="$slip" />
    <p class="foot">Made by computer. No signature is needed.</p>
</div>
</body>
</html>
