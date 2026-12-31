@extends('layouts.app')
@section('title', 'Fee Checkout')

@section('content')
<div class="space-y-5">
    <form method="GET" action="{{ route('admin.fee-checkout') }}" class="flex gap-3 bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <input type="search" name="search" value="{{ request('search') }}" @if(!$student) autofocus @endif aria-label="Find a student"
               class="flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
               placeholder="Student, admission no, parent name or phone, or challan no">
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90 transition-opacity">Find</button>
    </form>

    @if(!$student)
        @if($found === null)
        <div class="bg-white rounded-xl border border-slate-200 p-12 text-center">
            <span class="material-symbols-outlined text-slate-300" style="font-size:48px">point_of_sale</span>
            <p class="text-slate-500 mt-2">Find a student to start a payment.</p>
        </div>
        @else
        <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3">
            @forelse($found as $match)
            @php $dues = $match->invoices->sum(fn ($invoice) => $invoice->amountDue()); @endphp
            <a href="{{ route('admin.fee-checkout', ['student' => $match->id]) }}" class="flex items-center justify-between gap-3 bg-white rounded-xl border border-slate-200 p-4 shadow-sm hover:border-primary transition-colors">
                <span class="min-w-0">
                    <span class="block font-bold text-slate-900">{{ $match->user->name }}</span>
                    <span class="block text-xs text-slate-500">{{ $match->student_id }} • {{ $match->gradeLevel?->name }}{{ $match->status === 'active' ? '' : ' • ' . ucfirst($match->status) }}</span>
                    <span class="block text-xs text-slate-500">{{ $match->guardians->first()?->user->name }}</span>
                </span>
                <span class="text-sm font-bold flex-shrink-0 {{ $dues > 0 ? 'text-red-600' : 'text-emerald-600' }}">@money($dues)</span>
            </a>
            @empty
            <p class="sm:col-span-2 xl:col-span-3 bg-white rounded-xl border border-slate-200 p-12 text-center text-slate-500">No student found.</p>
            @endforelse
        </div>
        @if($found->count() === 20)
        <p class="text-sm text-slate-500">Showing the first 20. Type more of the name to narrow it down.</p>
        @endif
        @endif
    @else
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $student->user->name }}</h2>
            <p class="text-sm text-slate-500">{{ $student->student_id }} • {{ $student->gradeLevel?->name }}</p>
        </div>
        <a href="{{ route('fees.student', $student) }}" class="text-sm text-primary font-bold hover:underline">All fees and payments</a>
    </div>

    @if($paid->isNotEmpty())
    @include('fees._checkout-done')
    @elseif($unpaid->isEmpty())
    <div class="bg-white rounded-xl border border-slate-200 p-12 text-center">
        <span class="material-symbols-outlined text-emerald-500" style="font-size:48px">check_circle</span>
        <p class="text-slate-500 mt-2">Nothing to pay.</p>
    </div>
    @else
    @include('fees._checkout-form')
    @endif
    @endif
</div>
@endsection
