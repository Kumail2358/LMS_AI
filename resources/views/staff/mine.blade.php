@extends('layouts.app')
@section('title', 'My Leave')

@section('content')
@php
    $names  = \App\Models\StaffAttendance::STATUSES + ['leave' => 'On leave'];
    $counts = $days->pluck('status')->filter()->countBy();
@endphp
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">My Leave and Attendance</h2>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @foreach($balances as $balance)
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs text-slate-500 font-medium">{{ $balance['type']->name }}, {{ today()->year }}</p>
            <p class="text-xl font-bold text-slate-900 mt-1">{{ $balance['left'] === null ? 'No limit' : "{$balance['left']} left" }}</p>
            <p class="text-xs text-slate-500">{{ $balance['taken'] }} taken{{ $balance['waiting'] ? ", {$balance['waiting']} waiting" : '' }}{{ $balance['type']->is_paid ? '' : ', unpaid' }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        <form method="POST" action="{{ route('my-leave.store') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            @csrf
            <h3 class="font-bold text-slate-900">Ask for Leave</h3>
            <x-leave-fields :types="$balances->map(fn ($balance) => $balance['type']->name)" />
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Send Request</button>
        </form>

        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <h3 class="font-bold text-slate-900 px-5 py-4">My Requests</h3>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-slate-100 border-t border-slate-100">
                    @forelse($requests as $request)
                    <tr class="align-top">
                        <td class="px-5 py-3 font-bold text-slate-900">{{ $request->type->name }}<span class="block text-xs font-normal text-slate-500">{{ $request->period }}, {{ $request->days }} day(s)</span></td>
                        <td class="px-5 py-3"><x-leave-status :request="$request" /></td>
                        <td class="px-5 py-3 text-right">
                            @if($request->canBeWithdrawn())
                            <form method="POST" action="{{ route('my-leave.cancel', $request) }}">@csrf<button type="submit" class="text-xs text-red-600 font-bold hover:underline">Cancel</button></form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td class="text-center py-10 text-slate-400">You have not asked for leave yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-5 py-3">{{ $requests->links() }}</div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <h3 class="font-bold text-slate-900">Attendance, {{ $month->format('F Y') }}</h3>
                <p class="text-xs text-slate-500">{{ $counts->isEmpty() ? 'Nothing was marked this month.' : $counts->map(fn ($count, $status) => "{$names[$status]}: {$count}")->implode(', ') }}</p>
            </div>
            <form method="GET" class="flex gap-2">
                <input type="month" name="month" aria-label="Month" value="{{ $month->format('Y-m') }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2 text-sm">
                <button type="submit" class="px-4 py-2 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Show</button>
            </form>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-6">
            @foreach($days as $date => $day)
            @continue(!$day['status'])
            <p class="flex justify-between gap-3 text-sm py-1.5 border-b border-slate-50">
                <span class="text-slate-600">{{ \Illuminate\Support\Carbon::parse($date)->format('D, d M') }}</span>
                <span class="font-bold text-slate-900">{{ $names[$day['status']] }}@if($day['record']?->arrived_at)<span class="font-normal text-slate-500"> in {{ $day['record']->arrived_at }}{{ $day['record']->left_at ? ", out {$day['record']->left_at}" : '' }}</span>@endif</span>
            </p>
            @endforeach
        </div>
    </div>
</div>
@endsection
