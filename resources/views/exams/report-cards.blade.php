@php $school = $section->institution; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $exam->name }} Report Card{{ $cards->count() === 1 ? ' - ' . $cards->first()['student']->user->name : 's' }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Arial, sans-serif; font-size: 13px; color: #111; background: #fff; }
    .bar { padding: 12px; text-align: center; }
    .bar button { padding: 8px 20px; background: #1A365D; color: #fff; border: 0; border-radius: 8px; font-weight: 700; cursor: pointer; }
    .bar p { margin-top: 8px; color: #b45309; }
    .card { max-width: 720px; margin: 0 auto 32px; padding: 12px; break-after: page; }
    .card:last-child { break-after: auto; }
    .head { text-align: center; border-bottom: 3px solid #1A365D; padding-bottom: 12px; margin-bottom: 14px; }
    .head img { height: 56px; }
    h1 { font-size: 22px; color: #1A365D; overflow-wrap: anywhere; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    .info td { padding: 4px 0; width: 25%; }
    .marks th, .marks td { border: 1px solid #94a3b8; padding: 7px 8px; text-align: center; }
    .marks th { background: #1A365D; color: #fff; font-size: 11px; }
    .marks th:first-child, .marks td:first-child { text-align: left; }
    .fail { color: #b91c1c; font-weight: 700; }
    .totals td { font-weight: 700; background: #f1f5f9; }
    .scale { font-size: 11px; color: #475569; }
    .sign { margin-top: 22mm; display: flex; justify-content: space-between; }
    .sign span { border-top: 1px solid #111; width: 28%; text-align: center; padding-top: 4px; }
    @media print { .bar { display: none; } .card { margin-bottom: 0; } body { print-color-adjust: exact; -webkit-print-color-adjust: exact; } }
</style>
</head>
<body>
<div class="bar">
    @if($cards->isEmpty())
    <p>There are no report cards for this class.</p>
    @else
    @include('layouts._print-back')<button onclick="window.print()">Print or Save as PDF</button>
    @if($cards->contains('complete', false))<p>{{ $cards->where('complete', false)->count() }} card(s) still have marks missing.</p>@endif
    @endif
</div>
@foreach($cards as $card)
@php $student = $card['student']; @endphp
<section class="card">
    <div class="head">
        @if($school->logo)<img src="{{ asset('storage/' . $school->logo) }}" alt="">@endif
        <h1>{{ $school->name }}</h1>
        <p>{{ $section->campus?->name }}</p>
        <p><strong>{{ $exam->name }} Report Card, {{ $exam->academicYear->name }}</strong></p>
    </div>
    <table class="info">
        <tr><td>Student</td><td><strong>{{ $student->user->name }}</strong></td><td>Admission no</td><td>{{ $student->student_id }}</td></tr>
        <tr><td>Parent</td><td>{{ $student->guardians->sortByDesc('pivot.is_primary')->first()?->user->name }}</td><td>Class</td><td>{{ $section->gradeLevel?->name }} {{ $section->name }}</td></tr>
    </table>
    <table class="marks">
        <tr><th>Subject</th><th>Total</th><th>Pass</th><th>Obtained</th><th>Grade</th><th>Result</th></tr>
        @foreach($card['rows'] as $row)
        <tr>
            <td>{{ $row['paper']->subject->name }}</td>
            <td>{{ $row['paper']->total_marks }}</td>
            <td>{{ $row['paper']->pass_marks }}</td>
            @if(!$row['entered'])
            <td colspan="3">Not marked yet</td>
            @else
            <td>{{ $row['marks'] ?? 'Absent' }}</td>
            <td>{{ $row['grade'] }}</td>
            <td class="{{ $row['passed'] ? '' : 'fail' }}">{{ $row['passed'] ? 'Pass' : 'Fail' }}</td>
            @endif
        </tr>
        @endforeach
        <tr class="totals"><td>Total</td><td>{{ $card['total'] }}</td><td></td><td>{{ $card['obtained'] }}</td><td>{{ $card['grade'] }}</td><td>{{ $card['percent'] === null ? '' : $card['percent'] . '%' }}</td></tr>
    </table>
    <table class="info">
        <tr>
            <td>Result</td><td><strong class="{{ $card['complete'] && !$card['passed'] ? 'fail' : '' }}">{{ $card['complete'] ? ($card['passed'] ? 'Pass' : 'Fail') : 'Waiting for marks' }}</strong></td>
            <td>Position in class</td><td>{{ $card['complete'] && $card['position'] ? "{$card['position']} of {$card['of']}" : '' }}</td>
        </tr>
        <tr><td>Attendance</td><td>{{ $card['attendance'] === null ? 'Not recorded' : $card['attendance'] . '%' }}</td><td></td><td></td></tr>
    </table>
    <p class="scale">Grades: @foreach($school->gradingScale() as $step){{ $step['grade'] }} from {{ $step['min'] }}%{{ $loop->last ? '.' : ', ' }}@endforeach</p>
    <div class="sign"><span>Class Teacher</span><span>Principal</span><span>Parent</span></div>
</section>
@endforeach
</body>
</html>
