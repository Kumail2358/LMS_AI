{{-- Expects $receipts: the payments on each receipt. Several print on a page each. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Receipt {{ $receipts->map(fn ($payments) => $payments->first()->receipt_number)->join(', ') }}</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Arial, sans-serif; font-size: 13px; color: #000; background: #fff; }
    .page { max-width: 560px; margin: 0 auto; padding: 24px; }
    button { margin-bottom: 16px; padding: 8px 20px; background: #1A365D; color: #fff; border: 0; border-radius: 8px; font-weight: 700; cursor: pointer; }
    h1 { font-size: 18px; text-align: center; }
    .sub { text-align: center; margin: 4px 0 16px; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 7px 8px; border: 1px solid #000; overflow-wrap: anywhere; }
    td:first-child { width: 40%; }
    .paid td { font-weight: 700; font-size: 15px; }
    .foot { margin-top: 16px; font-size: 11px; }
    .receipt + .receipt { margin-top: 40px; }
    @media print { button { display: none; } .receipt + .receipt { margin-top: 0; break-before: page; } }
</style>
</head>
<body>
<div class="page">
    @include('layouts._print-back')<button onclick="window.print()">Print {{ $receipts->count() > 1 ? 'Receipts' : 'Receipt' }}</button>
    @foreach($receipts as $payments)
    @php $payment = $payments->first(); $invoice = $payment->invoice; $student = $invoice->student; @endphp
    <div class="receipt">
    <h1>{{ $invoice->institution->name }}</h1>
    <p class="sub">{{ $invoice->campus?->name }}<br><strong>Fee Receipt</strong></p>
    <table>
        <tr><td>Receipt no</td><td>{{ $payment->receipt_number }}</td></tr>
        @if($payment->bookReceipt)
        <tr><td>Book receipt no</td><td>{{ $payment->bookReceipt->number }}</td></tr>
        @endif
        @if($offline = \App\Services\OfflineFees::ofReceipt($payment))
        <tr><td>Offline receipt no</td><td>{{ $offline->receipt_number }}</td></tr>
        @endif
        <tr><td>Date received</td><td>{{ $payment->paid_at->format('d M Y') }}</td></tr>
        <tr><td>Student</td><td>{{ $student->user->name }} ({{ $student->student_id }})</td></tr>
        <tr><td>Class</td><td>{{ $student->gradeLevel?->name }}</td></tr>
        @if($payments->count() === 1)
        <tr><td>For</td><td>{{ $invoice->title }} ({{ $invoice->invoice_number }})</td></tr>
        @endif
        <tr><td>Paid by</td><td>{{ $payment->method_label }}, ref {{ $payment->transaction_id }}</td></tr>
        @if($payments->count() > 1)
        @foreach($payments as $part)
        <tr><td>{{ $part->invoice->title }}<br>{{ $part->invoice->invoice_number }}</td><td>@money($part->amount)</td></tr>
        @endforeach
        @endif
        <tr class="paid"><td>Amount received</td><td>@money($payments->sum('amount'))</td></tr>
        <tr><td>Still to pay on {{ $payments->count() > 1 ? 'these bills' : 'this bill' }} today</td><td>@money($payments->sum(fn ($part) => $part->invoice->amountDue()))</td></tr>
    </table>
    {{-- Only once every bill on the receipt is settled. --}}
    @if($payments->every(fn ($part) => $part->invoice->stamp()))
    @include('fees._stamp', ['stamp' => $payments->every(fn ($part) => $part->invoice->stamp() === 'CASH') ? 'CASH' : 'PAID'])
    @endif
    <p class="foot">Received by {{ $payment->processedBy?->name ?? 'the school office' }}.</p>
    </div>
    @endforeach
</div>
</body>
</html>
