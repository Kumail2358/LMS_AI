@extends('layouts.app')
@section('title', 'Check the Workbooks')

@php
$money  = fn ($amount) => $campus->institution->formatMoney($amount);
$totals = $check['totals'];
$last   = \Illuminate\Support\Carbon::create($plan['year'], 4)->addMonths($plan['months'] - 1)->format('F Y');
@endphp

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">Check the Workbooks</h2>
        <p class="text-sm text-slate-500">{{ $campus->name }} • April {{ $plan['year'] }} to {{ $last }} • Nothing is saved yet</p>
    </div>

    @if($check['errors'])
    <div class="bg-red-50 border border-red-200 text-red-800 rounded-xl px-4 py-3 text-sm">
        <p class="font-semibold mb-1">These must be put right before the import. Then upload the files again:</p>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach(array_slice($check['errors'], 0, 50) as $error)<li>{{ $error }}</li>@endforeach
        </ul>
        @if(count($check['errors']) > 50)<p class="mt-1">And {{ count($check['errors']) - 50 }} more.</p>@endif
    </div>
    @endif

    <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([
            'Students' => number_format($totals['students']),
            'Fees a month' => $money($totals['monthly']),
            "Owed up to {$last}" => $money($totals['owed']),
            number_format($totals['receipts']) . ' receipts' => $money($totals['received']),
        ] as $label => $figure)
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <dt class="text-xs text-slate-500">{{ $label }}</dt>
            <dd class="text-lg font-black text-slate-900">{{ $figure }}</dd>
        </div>
        @endforeach
    </dl>

    @include('fees._figures')

    @if($check['changes'])
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h3 class="font-bold text-slate-900 mb-2">What Changes in OmniEdu</h3>
        <ul class="list-disc list-inside text-sm text-slate-700 space-y-1">
            @foreach($check['changes'] as $change)<li>{{ $change }}</li>@endforeach
        </ul>
    </div>
    @endif

    @if($plan['notes'])
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-5 text-sm text-amber-900">
        <h3 class="font-bold mb-1">Please Look at These ({{ count($plan['notes']) }})</h3>
        <p class="mb-2">They do not stop the import.</p>
        <ul class="list-disc list-inside space-y-1">
            @foreach($plan['notes'] as $note)<li>{{ $note }}</li>@endforeach
        </ul>
    </div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        <ul class="list-disc list-inside text-sm text-slate-700 space-y-1">
            <li>All receipts are recorded as cash, because the workbooks do not say how a fee was paid.</li>
            <li>No late fine is added to the months imported here.</li>
            <li>No messages are sent. Parents cannot sign in until you add their email and invite them.</li>
            <li>Make a backup of the database first. There is no button that takes an import back.</li>
        </ul>
        <div class="flex flex-wrap gap-3">
            @unless($check['errors'])
            <form method="POST" action="{{ route('admin.students.workbooks.store') }}" onsubmit="this.querySelector('button').disabled = true">
                @csrf
                <input type="hidden" name="token" value="{{ $plan['token'] }}">
                <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity disabled:opacity-50">Import {{ number_format($totals['students']) }} Students</button>
            </form>
            @endunless
            <form method="POST" action="{{ route('admin.students.workbooks.destroy') }}">
                @csrf @method('DELETE')
                <button type="submit" class="px-6 py-3 border border-slate-200 bg-white text-slate-700 rounded-xl font-bold text-sm hover:bg-slate-50 transition-colors">Cancel</button>
            </form>
        </div>
    </div>
</div>
@endsection
