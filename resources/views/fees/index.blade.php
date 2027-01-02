@extends('layouts.app')
@section('title', 'Fee Management')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-black text-slate-900">Fee Management</h2>
        @if($student)
        <p class="text-sm text-slate-500">{{ $student->user->name }} • {{ $student->student_id }}</p>
        @endif
    </div>

    @if($siblings->count() > 1)
    <div class="flex gap-2 flex-wrap">
        @foreach($siblings as $child)
        <a href="{{ route('fees.student', $child) }}"
           class="px-4 py-2 rounded-xl text-sm font-bold {{ $child->is($student) ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary' }}">{{ $child->user->name }}</a>
        @endforeach
    </div>
    @endif

    {{-- Summary --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @php
        $totalInvoiced = $invoices->sum('net_amount');
        $totalPaid     = $invoices->sum(fn($i) => $i->amountPaid());
        $totalDue      = $invoices->sum(fn($i) => $i->amountDue());
        $overdue       = $invoices->filter(fn($i) => $i->isOverdue())->count();
        @endphp
        <div class="bg-white rounded-xl border border-slate-200 p-4 text-center shadow-sm">
            <p class="text-xs text-slate-500">Total Invoiced</p>
            <p class="text-xl font-black text-slate-900">@money($totalInvoiced)</p>
        </div>
        <div class="bg-emerald-50 rounded-xl border border-emerald-200 p-4 text-center">
            <p class="text-xs text-emerald-600">Paid</p>
            <p class="text-xl font-black text-emerald-700">@money($totalPaid)</p>
        </div>
        <div class="bg-amber-50 rounded-xl border border-amber-200 p-4 text-center">
            <p class="text-xs text-amber-600">Outstanding</p>
            <p class="text-xl font-black text-amber-700">@money($totalDue)</p>
        </div>
        <div class="bg-{{ $overdue > 0 ? 'red' : 'slate' }}-50 rounded-xl border border-{{ $overdue > 0 ? 'red' : 'slate' }}-200 p-4 text-center">
            <p class="text-xs text-{{ $overdue > 0 ? 'red' : 'slate' }}-600">Overdue</p>
            <p class="text-xl font-black text-{{ $overdue > 0 ? 'red' : 'slate' }}-700">{{ $overdue }}</p>
        </div>
    </div>

    @if(session('receipt'))
    <a href="{{ route('fees.receipt', session('receipt')) }}" target="_blank" class="inline-block text-sm text-primary font-bold hover:underline">Print the receipt for this payment</a>
    @endif

    @if($unpaid->isNotEmpty())
    @include('fees._collect')
    @elsecannot('fees.manage')
    <p class="text-sm text-slate-500">Pay at the school office. Payments show here once the office records them.</p>
    @endif

    @can('fees.manage')
    <form method="POST" action="{{ route('admin.fees.arrangement', $student) }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3">
        @csrf @method('PUT')
        <h3 class="font-bold text-slate-900">Fee Arrangement</h3>
        <div class="grid sm:grid-cols-2 gap-4 items-start">
            <div>
                <x-field name="tuition_discount_percent" label="Tuition discount (%)" type="number" min="0" max="100" step="0.01" :value="(float) $student->tuition_discount_percent" />
                <p class="text-xs text-slate-500 mt-1">50 is half fee. It comes off tuition only, so the other fees stay whole.</p>
            </div>
            <x-field name="fee_discount_percent" label="Discount on the whole challan (%)" type="number" min="0" max="100" step="0.01" :value="(float) $student->fee_discount_percent" />
            <div>
                <p class="text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Optional fees this student pays</p>
                @forelse($optionalFees as $fee)
                <label class="flex items-center gap-2 text-sm py-1">
                    <input type="checkbox" name="optional_fee_ids[]" value="{{ $fee->id }}" @checked($student->optionalFees->contains($fee)) class="rounded border-slate-300 text-primary focus:ring-primary">
                    {{ $fee->name }}
                </label>
                @empty
                <p class="text-sm text-slate-400">No optional fees. To make one, set a fee to Optional on the Fee Types page.</p>
                @endforelse
            </div>
            <div>
                <x-field name="update_from" label="Also change unpaid bills from" type="month" :value="today()->format('Y-m')" />
                <p class="text-xs text-slate-500 mt-1">Leave it empty to change new bills only. Bills with a payment never change.</p>
            </div>
        </div>
        <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Save Arrangement</button>
    </form>
    @endcan

    @if($preview)
    @include('fees._preview')
    @endif

    @if($scholarships->isNotEmpty() || auth()->user()->can('fees.manage'))
    @include('fees._student-scholarships')
    @endif

    @if($months->isNotEmpty())
    @include('fees._months')
    @endif

    {{-- Invoices --}}
    @forelse($invoices as $invoice)
    @php
    $paid   = $invoice->amountPaid();
    $due    = $invoice->amountDue();
    $pct    = $invoice->net_amount > 0 ? round($paid / $invoice->net_amount * 100) : 0;
    $sbadge = ['paid'=>'bg-emerald-50 text-emerald-700 border-emerald-200','partial'=>'bg-blue-50 text-blue-700 border-blue-200','pending'=>'bg-amber-50 text-amber-700 border-amber-200','overdue'=>'bg-red-50 text-red-700 border-red-200'][$invoice->display_status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
    @endphp
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-start justify-between gap-4 flex-wrap mb-4">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold border {{ $sbadge }} capitalize">{{ $invoice->display_status }}</span>
                    <span class="text-xs text-slate-400 font-mono">{{ $invoice->invoice_number }}</span>
                </div>
                <h3 class="font-bold text-slate-900">{{ $invoice->title }}</h3>
                <p class="text-xs text-slate-500 mt-0.5">Due {{ $invoice->due_date->format('M d, Y') }} • {{ $invoice->academicYear->name ?? '' }}</p>
            </div>
            <div class="text-right">
                <p class="text-2xl font-black text-slate-900">@money($invoice->net_amount)</p>
                @if($due > 0)
                <p class="text-xs text-red-600 font-bold">@money($due) remaining</p>
                @endif
            </div>
        </div>

        {{-- Progress bar --}}
        <div class="mb-4">
            <div class="flex justify-between text-xs text-slate-500 mb-1">
                <span>Paid: @money($paid)</span>
                <span>{{ $pct }}%</span>
            </div>
            <div class="h-2 bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full {{ $pct >= 100 ? 'bg-emerald-500' : 'bg-primary' }} rounded-full transition-all" style="width: {{ $pct }}%"></div>
            </div>
        </div>

        <div class="flex gap-2">
            <a href="{{ route('fees.invoice', $invoice) }}"
               class="flex-1 py-2.5 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold text-center hover:border-primary hover:text-primary transition-colors">
                View Invoice
            </a>
        </div>
    </div>
    @empty
    <div class="bg-white rounded-xl border border-slate-200 p-12 text-center">
        <span class="material-symbols-outlined text-slate-300" style="font-size:48px">receipt_long</span>
        <p class="text-slate-500 mt-2">No invoices found.</p>
    </div>
    @endforelse
</div>
@endsection
