@php $figure = fn ($value) => number_format($value, floor($value) == $value ? 0 : 2); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Fees, {{ $title }}</title>
<style>
    @page { size: A4 landscape; margin: 8mm; }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Arial, sans-serif; font-size: 10px; color: #000; background: #fff; padding: 16px; }
    button { margin-bottom: 16px; padding: 8px 20px; background: #1A365D; color: #fff; border: 0; border-radius: 8px; font-weight: 700; cursor: pointer; }
    h1 { font-size: 16px; }
    p { margin: 2px 0 10px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #000; padding: 3px 4px; text-align: right; vertical-align: top; }
    th:nth-child(2), td:nth-child(2) { text-align: left; }
    small { display: block; font-size: 7.5px; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    .total td { font-weight: 700; }
    @media print { body { padding: 0; } button { display: none; } }
</style>
</head>
<body>
    @include('layouts._print-back')<button onclick="window.print()">Print Sheet</button>
    <h1>{{ auth()->user()->institution->name }}: {{ $title }}</h1>
    <p>Fees from {{ $months->first()->format('F Y') }} to {{ $months->last()->format('F Y') }}. Printed {{ today()->format('d M Y') }}. X means unpaid.</p>
    <table>
        <thead>
            <tr>
                <th>#</th><th>Student</th>
                @foreach($months as $month)<th>{{ $month->format('M y') }}</th>@endforeach
                <th>Months owed</th>@if($earlier > 0)<th>Earlier</th>@endif<th>Total owed</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $row['student']->user->name }}<small>{{ $row['student']->student_id }}{{ $row['parent'] ? ", {$row['parent']}" : '' }}{{ $row['student']->tuition_discount_label ? ", {$row['student']->tuition_discount_label}" : '' }}</small></td>
                @foreach($row['cells'] as $cell)
                <td>@if($cell){{ $cell['paid'] > 0 || $cell['due'] <= 0 ? $figure($cell['paid']) : 'X' }}@if($cell['paid'] > 0 && $cell['due'] > 0)<small>owes {{ $figure($cell['due']) }}</small>@endif<small>{{ implode(' ', $cell['receipts']) }}</small>@endif</td>
                @endforeach
                <td>{{ $row['months'] ?: '' }}</td>@if($earlier > 0)<td>{{ $row['earlier'] > 0 ? $figure($row['earlier']) : '' }}</td>@endif<td>{{ $figure($row['due']) }}</td>
            </tr>
            @endforeach
            {{-- In the body, because a table footer repeats on every page. --}}
            @foreach(['paid' => 'Received', 'due' => 'Still owed'] as $part => $label)
            <tr class="total">
                <td></td><td>{{ $label }}</td>
                @foreach($totals as $total)<td>{{ $figure($total[$part]) }}</td>@endforeach
                <td></td>@if($earlier > 0)<td>{{ $part === 'due' ? $figure($earlier) : '' }}</td>@endif<td>{{ $figure($part === 'due' ? $due : $totals->sum('paid')) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
