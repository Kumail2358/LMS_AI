<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Record — {{ $student->user->name }}</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Arial, sans-serif; font-size: 12px; color: #1e293b; background: #fff; }
    .page { max-width: 800px; margin: 0 auto; padding: 40px 48px; }
    .header { display: flex; align-items: center; gap: 16px; border-bottom: 3px solid #1A365D; padding-bottom: 16px; margin-bottom: 24px; }
    .header-logo { width: 64px; height: 64px; background: #1A365D; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: white; font-size: 28px; font-weight: 900; flex-shrink: 0; }
    .header-title h1 { font-size: 20px; font-weight: 900; color: #1A365D; }
    .header-title p { font-size: 11px; color: #64748b; margin-top: 2px; }
    .section { margin-bottom: 20px; }
    .section-title { background: #1A365D; color: white; padding: 6px 12px; border-radius: 6px; font-size: 11px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 6px 10px; text-align: left; border-bottom: 1px solid #f1f5f9; }
    th { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #64748b; background: #f8fafc; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 9999px; font-size: 10px; font-weight: 700; }
    .badge-red { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
    .badge-green { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; }
    .footer { margin-top: 32px; border-top: 1px solid #e2e8f0; padding-top: 16px; display: flex; justify-content: space-between; font-size: 10px; color: #94a3b8; }
    @media print {
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .no-print { display: none; }
    }
</style>
</head>
<body>
<div class="page">
    {{-- Print button (no print) --}}
    <button onclick="window.print()" class="no-print" style="margin-bottom:16px;padding:8px 20px;background:#1A365D;color:white;border:none;border-radius:8px;font-weight:700;cursor:pointer;font-size:12px;">
        Print Record
    </button>

    {{-- Header --}}
    <div class="header">
        <div class="header-logo">{{ strtoupper(substr($student->user->name, 0, 1)) }}</div>
        <div class="header-title">
            <h1>Student Digital Master Record</h1>
            <p>{{ $student->institution?->name ?? config('app.name') }} • Generated {{ now()->format('M d, Y g:i A') }}</p>
        </div>
    </div>

    {{-- Student Info --}}
    <div class="section">
        <div class="section-title">Personal & Academic Information</div>
        <table>
            <tr>
                <td><strong>Full Name:</strong> {{ $student->user->name }}</td>
                <td><strong>Student ID:</strong> {{ $student->student_id }}</td>
            </tr>
            <tr>
                <td><strong>Email:</strong> {{ $student->user->email }}</td>
                <td><strong>Grade Level:</strong> {{ $student->gradeLevel?->name ?? '—' }}</td>
            </tr>
            <tr>
                <td><strong>Date of Birth:</strong> {{ $student->date_of_birth?->format('M d, Y') ?? '—' }}</td>
                <td><strong>Gender:</strong> {{ ucfirst($student->gender ?? '—') }}</td>
            </tr>
            <tr>
                <td><strong>Blood Type:</strong> {{ $student->studentRecord?->blood_type ?? '—' }}</td>
                <td><strong>Nationality:</strong> {{ $student->studentRecord?->nationality ?? '—' }}</td>
            </tr>
            <tr>
                <td colspan="2"><strong>Address:</strong> {{ $student->studentRecord?->address ?? '—' }}</td>
            </tr>
        </table>
    </div>

    {{-- Academic Records --}}
    <div class="section">
        <div class="section-title">Academic Grades</div>
        <table>
            <thead>
                <tr>
                    <th>Course</th>
                    <th>Teacher</th>
                    @foreach($gradingPeriods as $gp)<th>{{ $gp }}</th>@endforeach
                    <th>Average</th>
                    <th>Grade</th>
                </tr>
            </thead>
            <tbody>
            @foreach($courseGrades as $item)
            @php
            $avg = $item['average'];
            $letter = $avg !== null ? \App\Models\Grade::computeLetterGrade($avg) : '—';
            @endphp
            <tr>
                <td>{{ $item['course']->subject->name }}</td>
                <td>{{ $item['course']->teacher->user->name ?? '—' }}</td>
                @foreach($gradingPeriods as $gp)
                @php $g = collect($item['grades'])->firstWhere('grading_period', $gp); @endphp
                <td>{{ $g ? number_format($g->score, 0).'%' : '—' }}</td>
                @endforeach
                <td>{{ $avg !== null ? number_format($avg,1).'%' : '—' }}</td>
                <td><strong>{{ $letter }}</strong></td>
            </tr>
            @endforeach
            @if(isset($gpa))
            <tr>
                <td colspan="{{ 2 + count($gradingPeriods) }}" style="text-align:right"><strong>Semester GPA:</strong></td>
                <td colspan="2"><strong>{{ number_format($gpa, 2) }}</strong></td>
            </tr>
            @endif
            </tbody>
        </table>
    </div>

    {{-- Disciplinary --}}
    @if($student->disciplinaryRecords->count() > 0)
    <div class="section">
        <div class="section-title">Disciplinary Records</div>
        <table>
            <thead><tr><th>Date</th><th>Type</th><th>Description</th></tr></thead>
            <tbody>
            @foreach($student->disciplinaryRecords as $dr)
            <tr>
                <td>{{ $dr->date->format('M d, Y') }}</td>
                <td><span class="badge badge-red">{{ ucfirst(str_replace('_',' ',$dr->type)) }}</span></td>
                <td>{{ $dr->description }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif

    {{-- Extracurricular --}}
    @if($student->extracurricularActivities->count() > 0)
    <div class="section">
        <div class="section-title">Extracurricular Activities</div>
        <table>
            <thead><tr><th>Activity</th><th>Category</th><th>Role</th><th>Year</th><th>Achievement</th></tr></thead>
            <tbody>
            @foreach($student->extracurricularActivities as $ea)
            <tr>
                <td>{{ $ea->activity_name }}</td>
                <td>{{ ucfirst($ea->category) }}</td>
                <td>{{ $ea->role ?? '—' }}</td>
                <td>{{ $ea->year }}</td>
                <td>{{ $ea->achievement ?? '—' }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif

    {{-- Footer --}}
    <div class="footer">
        <span>{{ $student->institution?->name ?? config('app.name') }}</span>
        <span>Printed: {{ now()->format('M d, Y g:i A') }}</span>
        <span>OFFICIAL RECORD — NOT FOR UNOFFICIAL USE</span>
    </div>
</div>
</body>
</html>
