@extends('layouts.app')
@section('title', 'Staff Attendance')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Staff Attendance</h2>
            <p class="text-sm text-slate-500">{{ $date->format('l, d M Y') }}{{ $isOpen ? '' : ': the school is closed on this day' }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <form method="GET" class="flex gap-2">
                <input type="date" name="date" aria-label="Date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
                <button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Open</button>
            </form>
            <a href="{{ route('admin.staff-devices') }}" class="px-5 py-2.5 border border-slate-200 bg-white text-slate-700 rounded-xl text-sm font-bold hover:bg-slate-50">Devices</a>
            <a href="{{ route('admin.staff-attendance.month', ['month' => $date->format('Y-m')]) }}" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Month</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.staff-attendance.save') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
            @forelse($staff as $person)
            @php
                $day     = $days[$person->id];
                $record  = $day['record'] ?? null;
                $leave   = $day['leave'] ?? null;
                $onLeave = $leave && !$leave->is_half_day;
                $askKind = !$leave && $canRecordLeave[$person->id];
                $cycle   = \Illuminate\Support\Arr::except(\App\Models\StaffAttendance::STATUSES, 'half_day') + ($onLeave || $askKind ? ['leave' => 'On leave'] : []);
                $current = old("staff.{$person->id}.status", $day['status'] ?? ($leave ? 'half_day' : ($person->device_number ? 'absent' : 'present')));
            @endphp
            <div data-person-row class="px-5 py-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                <div class="flex-1 min-w-40">
                    <p class="text-sm font-bold text-slate-900">{{ $person->name }}</p>
                    <p class="text-xs text-slate-500">{{ $person->role->name }}{{ $person->campus ? ', ' . $person->campus->name : '' }}</p>
                    @if(isset($scans[$person->id]))<p class="text-xs text-slate-500">Scans: {{ $scans[$person->id]->map(fn ($scan) => $scan->scanned_at->format('H:i'))->unique()->implode(', ') }}</p>
                    @elseif($person->device_number)<p class="text-xs text-slate-500">No scans</p>@endif
                    @if($leave)<p class="text-xs font-bold text-blue-700">{{ $leave->type->name }}: {{ $leave->period }}</p>@endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if($askKind)
                    <select name="staff[{{ $person->id }}][leave_type_id]" data-only-for="leave" required aria-label="Kind of leave for {{ $person->name }}" @if($current !== 'leave') hidden disabled @endif
                            class="bg-slate-50 border border-slate-200 rounded-xl pl-3 pr-9 min-h-11 text-sm focus:ring-2 focus:ring-primary outline-none">
                        <option value="">Kind of leave</option>
                        @foreach($leaveTypes as $id => $name)<option value="{{ $id }}" @selected((string) old("staff.{$person->id}.leave_type_id") === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                    @endif
                    <button type="button" data-set-status="half_day" aria-label="Half day for {{ $person->name }}" class="min-h-11 px-3 border border-slate-200 rounded-xl text-xs font-bold text-slate-500 hover:border-violet-200 hover:text-violet-700">Half day</button>
                    <x-status-button :name="'staff[' . $person->id . '][status]'" :value="$current" :cycle="$cycle" :others="['half_day' => 'Half day']" :person="$person->name" />
                </div>
                <div class="w-full flex flex-wrap items-center gap-3 text-xs text-slate-500">
                    <label>In <input type="time" name="staff[{{ $person->id }}][arrived_at]" value="{{ old("staff.{$person->id}.arrived_at", $record?->arrived_at) }}" aria-label="Arrival time of {{ $person->name }}" class="bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-sm"></label>
                    <label>Out <input type="time" name="staff[{{ $person->id }}][left_at]" value="{{ old("staff.{$person->id}.left_at", $record?->left_at) }}" aria-label="Leaving time of {{ $person->name }}" class="bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-sm"></label>
                    <input type="text" name="staff[{{ $person->id }}][remarks]" maxlength="255" placeholder="Note" aria-label="Note for {{ $person->name }}" value="{{ old("staff.{$person->id}.remarks", $record?->remarks) }}"
                           class="flex-1 min-w-40 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>
            @empty
            <p class="text-center py-10 text-sm text-slate-400">No staff accounts yet. Add them on the Users page.</p>
            @endforelse
        </div>
        @if($staff->isNotEmpty())
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <p class="text-xs text-slate-500">Everyone starts as present unless they are on approved leave. Click the button to change it to late, absent, on leave and back to present.
                If you choose on leave for someone without approved leave, also choose the kind. It is then recorded under Staff Leave for that day. People with a device number start as absent until they scan.
                @if($school->staff_starts_at) If you enter an arrival time, OmniEdu decides between present and late.@endif</p>
            <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Save Attendance</button>
        </div>
        @endif
    </form>

    @if(!auth()->user()->campus_id)
    <form method="POST" action="{{ route('admin.staff-attendance.hours') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4 max-w-xl">
        @csrf @method('PUT')
        <div>
            <h3 class="font-bold text-slate-900">Late Rule</h3>
            <p class="text-xs text-slate-500">Anyone who arrives after the start time plus the extra minutes is late.</p>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <x-field name="staff_starts_at" label="Staff start at" type="time" :value="$school->staff_starts_at" />
            <x-field name="staff_grace_minutes" label="Extra minutes" type="number" min="0" max="240" :value="$school->staff_grace_minutes" required />
        </div>
        <button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl font-bold text-sm hover:bg-primary/5">Save Rule</button>
    </form>
    @endif
</div>
@endsection
