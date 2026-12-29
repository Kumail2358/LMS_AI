<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Fee Challan</title>
<style>
    @page { size: A4 landscape; margin: 8mm; }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Arial, sans-serif; font-size: 11px; color: #000; background: #fff; }
    .bar { padding: 12px; }
    .bar button { padding: 8px 20px; background: #1A365D; color: #fff; border: 0; border-radius: 8px; font-weight: 700; cursor: pointer; }
    .sheet { display: flex; width: 281mm; margin: 0 auto 8mm; break-after: page; break-inside: avoid; }
    .sheet:last-child { break-after: auto; }
    .copy { flex: 1; min-width: 0; padding: 4mm; border-right: 1px dashed #555; }
    .copy:last-child { border-right: 0; }
    .copy h1 { font-size: 14px; text-align: center; overflow-wrap: anywhere; }
    .copy .sub { text-align: center; margin: 2px 0 8px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    td { padding: 3px 4px; vertical-align: top; overflow-wrap: anywhere; }
    .fees td { border: 1px solid #000; }
    .fees td:last-child { text-align: right; white-space: nowrap; }
    .info td:first-child { width: 36%; }
    .total td { font-weight: 700; font-size: 12px; }
    .note { white-space: pre-line; margin-bottom: 6px; overflow-wrap: anywhere; }
    .sign { margin-top: 14mm; display: flex; justify-content: space-between; }
    .sign span { border-top: 1px solid #000; padding-top: 2px; width: 44%; text-align: center; }
    @media print { .bar { display: none; } .sheet { margin-bottom: 0; } }
</style>
</head>
<body>
<div class="bar">
    @if($invoices->isEmpty())
    <p>There are no unpaid challans to print.</p>
    @else
    @include('layouts._print-back')<button onclick="window.print()">Print {{ $invoices->count() }} Challan(s)</button>
    @endif
</div>
@foreach($invoices as $invoice)
@php $student = $invoice->student; $paid = $invoice->amountPaid(); $owed = $arrears[$invoice->id]; @endphp
<div class="sheet">
    @foreach(['Bank Copy', 'School Copy', 'Parent Copy'] as $copy)
    <section class="copy">
        <h1>{{ $invoice->institution->name }}</h1>
        <p class="sub">{{ $invoice->campus?->name }}<br><strong>Fee Challan: {{ $copy }}</strong></p>
        <table class="info">
            <tr><td>Challan no</td><td><strong>{{ $invoice->invoice_number }}</strong></td></tr>
            @if($invoice->oneBillNumber() && $invoice->amountDue() > 0)<tr><td>1BILL no</td><td><strong>{{ $invoice->oneBillNumber() }}</strong></td></tr>@endif
            <tr><td>Student</td><td><strong>{{ $student->user->name }}</strong></td></tr>
            <tr><td>Admission no</td><td>{{ $student->student_id }}</td></tr>
            <tr><td>Parent</td><td>{{ $student->guardians->sortByDesc('pivot.is_primary')->first()?->user->name }}</td></tr>
            <tr><td>Class</td><td>{{ $student->gradeLevel?->name }}</td></tr>
            <tr><td>For</td><td>{{ $invoice->title }}</td></tr>
            <tr><td>Due date</td><td><strong>{{ $invoice->due_date->format('d M Y') }}</strong></td></tr>
        </table>
        <table class="fees">
            @foreach($invoice->lines() as $line)
            <tr><td>{{ $line['name'] }}</td><td>@money($line['amount'])</td></tr>
            @endforeach
            @foreach($invoice->discounts() as $line)<tr><td>{{ $line['name'] }}</td><td>-@money($line['amount'])</td></tr>@endforeach
            @if($invoice->fine > 0)<tr><td>Fine</td><td>@money($invoice->fine)</td></tr>@endif
            @if($invoice->late_fine > 0)<tr><td>Late fine</td><td>@money($invoice->late_fine)</td></tr>@endif
            @if($paid > 0)<tr><td>Already paid</td><td>-@money($paid)</td></tr>@endif
            <tr class="total"><td>This challan</td><td>@money($invoice->amountDue())</td></tr>
            @if($owed > 0)
            <tr><td>Unpaid from earlier bills</td><td>@money($owed)</td></tr>
            <tr class="total"><td>Total payable</td><td>@money($invoice->amountDue() + $owed)</td></tr>
            @endif
        </table>
        @if($invoice->oneBillNumber() && $invoice->amountDue() > 0)<p class="note">To pay from your phone, open your bank or wallet app, choose 1BILL and enter the 1BILL number. It pays this challan only.</p>@endif
        @if($invoice->institution->lateFineText())<p class="note">{{ $invoice->institution->lateFineText() }}</p>@endif
        @if($invoice->institution->challan_note)<p class="note">{{ $invoice->institution->challan_note }}</p>@endif
        @include('fees._stamp')
        <div class="sign"><span>Depositor</span><span>Cashier</span></div>
    </section>
    @endforeach
</div>
@endforeach
</body>
</html>
