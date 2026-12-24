@extends('layouts.app')
@section('title', 'My Payslips')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <h2 class="text-xl font-black text-slate-900">My Payslips</h2>
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
        @forelse($slips as $slip)
        <a href="{{ route('payslips.show', $slip) }}" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-slate-50">
            <span class="font-bold text-slate-900">{{ $slip->month->format('F Y') }}<span class="block text-xs font-normal text-slate-500">{{ $slip->paid_on ? 'Paid on ' . $slip->paid_on->format('d M Y') : 'Not paid yet' }}</span></span>
            <span class="font-bold text-slate-900">@money($slip->net)</span>
        </a>
        @empty
        <p class="text-center py-10 text-sm text-slate-400">No payslips yet.</p>
        @endforelse
    </div>
    {{ $slips->links() }}
</div>
@endsection
