@extends('layouts.app')
@section('title', 'Attendance Record')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">My Attendance</h2>
    <x-daily-attendance :student="$student" />

    <div class="flex items-center justify-between">
        <h3 class="font-bold text-slate-900">By Subject</h3>
        <select id="courseFilter" onchange="filterCourse(this.value)"
                class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none">
            <option value="all">All Courses</option>
            @foreach($courses as $course)
            <option value="{{ $course->id }}">{{ $course->subject->name }}</option>
            @endforeach
        </select>
    </div>

    {{-- Summary cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @php
        $total   = $attendanceRecords->count();
        $present = $attendanceRecords->where('status','present')->count();
        $absent  = $attendanceRecords->where('status','absent')->count();
        $late    = $attendanceRecords->where('status','late')->count();
        $pct     = $total > 0 ? round(($present + $late) / $total * 100) : 0;
        @endphp
        <div class="bg-white rounded-xl border border-slate-200 p-4 text-center shadow-sm">
            <p class="text-2xl font-black text-primary">{{ $pct }}%</p>
            <p class="text-xs text-slate-500">Attendance Rate</p>
        </div>
        <div class="bg-emerald-50 rounded-xl border border-emerald-200 p-4 text-center">
            <p class="text-2xl font-black text-emerald-600">{{ $present }}</p>
            <p class="text-xs text-emerald-700">Present</p>
        </div>
        <div class="bg-red-50 rounded-xl border border-red-200 p-4 text-center">
            <p class="text-2xl font-black text-red-600">{{ $absent }}</p>
            <p class="text-xs text-red-700">Absent</p>
        </div>
        <div class="bg-amber-50 rounded-xl border border-amber-200 p-4 text-center">
            <p class="text-2xl font-black text-amber-600">{{ $late }}</p>
            <p class="text-xs text-amber-700">Late</p>
        </div>
    </div>

    {{-- Progress bar --}}
    @if($total > 0 && $pct < 75)
    <div class="bg-red-50 border border-red-200 rounded-xl p-4 flex items-center gap-3">
        <span class="material-symbols-outlined text-red-600">warning</span>
        <p class="text-sm font-bold text-red-700">Your attendance ({{ $pct }}%) is below the required 75%. Please contact your class teacher.</p>
    </div>
    @endif

    {{-- Records table --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Date</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Course</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Status</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Notes</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($attendanceRecords as $record)
                @php
                $badge = ['present'=>'bg-emerald-50 text-emerald-700 border-emerald-200','absent'=>'bg-red-50 text-red-700 border-red-200','late'=>'bg-amber-50 text-amber-700 border-amber-200','excused'=>'bg-blue-50 text-blue-700 border-blue-200'][$record->status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
                @endphp
                <tr class="hover:bg-slate-50 transition-colors" data-course="{{ $record->course_id }}">
                    <td class="px-5 py-3 font-medium text-slate-900">{{ \Carbon\Carbon::parse($record->date)->format('M d, Y') }}</td>
                    <td class="px-5 py-3 text-slate-600 hidden md:table-cell">{{ $record->course->subject->name ?? '—' }}</td>
                    <td class="px-5 py-3">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold border {{ $badge }} capitalize">{{ $record->status }}</span>
                    </td>
                    <td class="px-5 py-3 text-slate-500 text-xs hidden md:table-cell">{{ $record->remarks ?? '—' }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="text-center py-12 text-slate-400">
                        <span class="material-symbols-outlined" style="font-size:36px">fact_check</span>
                        <p class="mt-2">No attendance records found.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
function filterCourse(id) {
    document.querySelectorAll('tr[data-course]').forEach(row => {
        row.style.display = (id === 'all' || row.dataset.course == id) ? '' : 'none';
    });
}
</script>
@endsection
