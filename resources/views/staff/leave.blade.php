@extends('layouts.app')
@section('title', 'Staff Leave')

@section('content')
@php $me = auth()->user(); @endphp
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">Staff Leave</h2>
        <p class="text-sm text-slate-500">{{ $waiting->count() }} request(s) waiting for a decision</p>
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
            <h3 class="font-bold text-slate-900 px-5 py-4">Waiting</h3>
            @forelse($waiting as $request)
            <div class="px-5 py-4 flex flex-wrap items-center gap-4">
                <div class="flex-1 min-w-52">
                    <p class="text-sm font-bold text-slate-900">{{ $request->user->name }} <span class="font-normal text-slate-500">{{ $request->user->role->name }}</span></p>
                    <p class="text-sm text-slate-700">{{ $request->type->name }}: {{ $request->period }}, {{ $request->days }} day(s)</p>
                    @if($request->reason)<p class="text-xs text-slate-500">{{ $request->reason }}</p>@endif
                </div>
                @if($me->isAdmin() || !$request->user->is($me))
                <form method="POST" action="{{ route('admin.staff-leave.decide', $request) }}" class="flex flex-wrap gap-2">
                    @csrf
                    <input type="text" name="decision_note" maxlength="255" placeholder="Note (optional)" aria-label="Note to {{ $request->user->name }}" class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm w-40">
                    <button type="submit" name="status" value="approved" class="px-4 py-2 bg-emerald-600 text-white rounded-lg text-xs font-bold hover:opacity-90">Approve</button>
                    <button type="submit" name="status" value="rejected" class="px-4 py-2 border border-red-300 text-red-600 rounded-lg text-xs font-bold hover:bg-red-50">Reject</button>
                </form>
                @else
                <p class="text-xs text-slate-500">Someone else must decide on your leave.</p>
                @endif
            </div>
            @empty
            <p class="text-center py-10 text-sm text-slate-400">No requests are waiting.</p>
            @endforelse
        </div>

        <form method="POST" action="{{ route('admin.staff-leave.store') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            @csrf
            <div>
                <h3 class="font-bold text-slate-900">Record Leave</h3>
                <p class="text-xs text-slate-500">For leave you agreed in person. It counts as approved.</p>
            </div>
            <x-field name="user_id" label="Name" placeholder="Choose a person" :options="$staff->pluck('name', 'id')" required />
            <x-leave-fields :types="$types->pluck('name', 'id')" />
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Record Leave</button>
        </form>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <h3 class="font-bold text-slate-900 px-5 py-4">Decided</h3>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-y border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr><th class="px-5 py-3">Name</th><th class="px-5 py-3">Leave</th><th class="px-5 py-3 text-right">Days</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">By</th><th class="px-5 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($decided as $request)
                <tr class="align-top">
                    <td class="px-5 py-3 font-bold text-slate-900">{{ $request->user->name }}</td>
                    <td class="px-5 py-3">{{ $request->type->name }}<span class="block text-xs text-slate-500">{{ $request->period }}</span></td>
                    <td class="px-5 py-3 text-right">{{ $request->days }}</td>
                    <td class="px-5 py-3"><x-leave-status :request="$request" /></td>
                    <td class="px-5 py-3 text-slate-600">{{ $request->decider?->name }}</td>
                    <td class="px-5 py-3 text-right">
                        @if($request->status === 'approved' && ($me->isAdmin() || !$request->user->is($me)))
                        <form method="POST" action="{{ route('admin.staff-leave.decide', $request) }}">
                            @csrf
                            <button type="submit" name="status" value="cancelled" class="text-xs text-red-600 font-bold hover:underline">Cancel</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-10 text-slate-400">Nothing here yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-5 py-3">{{ $decided->links() }}</div>
    </div>

    @if(!$me->campus_id)
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div>
            <h3 class="font-bold text-slate-900">Kinds of Leave</h3>
            <p class="text-xs text-slate-500">Days are counted from January to December. Leave the days empty for no limit. Weekly days off and holidays on the calendar are not counted.</p>
        </div>
        @foreach([...$types, null] as $type)
        @php $bag = $type ? $errors->getBag("type{$type->id}") : null; @endphp
        <div class="flex flex-wrap items-end gap-3 {{ $loop->first ? '' : 'border-t border-slate-100 pt-4' }}">
            <form method="POST" action="{{ $type ? route('admin.staff-leave.types.update', $type) : route('admin.staff-leave.types.store') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                @if($type)@method('PUT')@endif
                <label class="text-xs font-bold text-slate-700">Name
                    <input type="text" name="name" value="{{ $type?->name ?? ($errors->has('name') ? old('name') : '') }}" maxlength="50" required class="block mt-1 w-48 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm font-normal"></label>
                <label class="text-xs font-bold text-slate-700">Days a year
                    <input type="number" name="days_per_year" value="{{ $type?->days_per_year }}" min="0" max="366" placeholder="No limit" class="block mt-1 w-28 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm font-normal"></label>
                <label class="text-xs font-bold text-slate-700">Salary
                    <select name="is_paid" class="block mt-1 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 pr-8 text-sm font-normal">
                        <option value="1" @selected($type?->is_paid ?? true)>Paid</option>
                        <option value="0" @selected($type && !$type->is_paid)>Unpaid</option>
                    </select></label>
                <button type="submit" class="px-4 py-2 border border-primary text-primary rounded-lg text-xs font-bold hover:bg-primary/5">{{ $type ? 'Save' : 'Add' }}</button>
            </form>
            @if($type)
            <form method="POST" action="{{ route('admin.staff-leave.types.destroy', $type) }}">@csrf @method('DELETE')<button type="submit" class="px-2 py-2 text-xs text-red-600 font-bold hover:underline">Delete</button></form>
            @endif
            @if($bag?->any())<p class="w-full text-red-500 text-xs">{{ $bag->first() }}</p>@endif
        </div>
        @endforeach
    </div>
    @endif
</div>
@endsection
