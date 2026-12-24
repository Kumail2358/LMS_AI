{{-- What a payslip adds up to. Used on screen and in print, so it keeps to plain table markup. --}}
@props(['slip'])
<table style="width:100%;border-collapse:collapse;font-size:14px">
    @foreach($slip->allLines() as $line)
    <tr style="border-bottom:1px solid #e2e8f0"><td style="padding:8px 4px">{{ $line['label'] }}</td><td style="padding:8px 4px;text-align:right;white-space:nowrap">{{ $line['amount'] < 0 ? '- ' : '' }}@money(abs($line['amount']))</td></tr>
    @endforeach
    <tr style="font-weight:700;font-size:16px"><td style="padding:10px 4px">Net pay</td><td style="padding:10px 4px;text-align:right;white-space:nowrap">@money($slip->net)</td></tr>
</table>
<p style="font-size:12px;margin-top:8px">
    School days: {{ $slip->days['working'] }}. Present {{ $slip->days['present'] }}, late {{ $slip->days['late'] }}, half day {{ $slip->days['half_day'] }}, absent {{ $slip->days['absent'] }}, on leave {{ $slip->days['leave'] }}{{ $slip->days['unmarked'] ? ", not marked {$slip->days['unmarked']}" : '' }}.
</p>
