@extends('layouts.app')
@section('title', 'Fee Administration')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Fee Administration</h2>
            <p class="text-sm text-slate-500">Manage invoices and track payments</p>
        </div>
        @can('fees.manage')
        <a href="{{ route('admin.fee-checkout') }}"
           class="flex items-center gap-2 px-5 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-sm font-bold ml-auto hover:border-primary hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:16px">point_of_sale</span> Fee Checkout
        </a>
        <a href="{{ route('admin.fees.invoice.create') }}"
           class="flex items-center gap-2 px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
            <span class="material-symbols-outlined" style="font-size:16px">add</span> New Invoice
        </a>
        @endcan
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach(['admin.fees.sheet' => 'Class Fee Sheet', 'admin.fees.day-book' => 'Day Book', 'admin.fees.class-summary' => 'Class Summary', 'admin.fees.challans' => 'Monthly Challans', 'admin.fees.classes' => 'Class Fees', 'admin.fees.optional' => 'Optional Fees', 'admin.fees.scholarships' => 'Scholarships', 'admin.fees.defaulters' => 'Defaulters', 'admin.fees.online' => 'Online Payments', 'admin.fees.offline' => 'Offline Payments', 'admin.fees.settings' => 'Late Fines and Challan Note'] as $page => $label)
        @continue(!in_array($page, ['admin.fees.sheet', 'admin.fees.day-book', 'admin.fees.class-summary', 'admin.fees.defaulters', 'admin.fees.online', 'admin.fees.offline'], true) && auth()->user()->cannot('fees.manage'))
        @continue($page === 'admin.fees.online' && auth()->user()->campus_id)
        <a href="{{ route($page) }}" class="px-4 py-2 bg-white border border-slate-200 rounded-xl text-sm font-bold text-slate-700 hover:border-primary hover:text-primary transition-colors">{{ $label }}</a>
        @endforeach
    </div>

    {{-- Summary tiles --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @php
        $totals = [
            'Total Invoiced'  => ['val'=>auth()->user()->institution->formatMoney($summary['total_invoiced']), 'color'=>'slate'],
            'Total Collected' => ['val'=>auth()->user()->institution->formatMoney($summary['total_collected']), 'color'=>'emerald'],
            'Outstanding'     => ['val'=>auth()->user()->institution->formatMoney($summary['total_outstanding']), 'color'=>'amber'],
            'Overdue Count'   => ['val'=>$summary['overdue_count'] ?? 0, 'color'=>'red'],
        ];
        @endphp
        @foreach($totals as $label => $t)
        <div class="bg-white rounded-xl border border-{{ $t['color'] }}-200 p-4 text-center shadow-sm">
            <p class="text-xs text-{{ $t['color'] }}-600 font-bold">{{ $label }}</p>
            <p class="text-xl font-black text-{{ $t['color'] }}-700 mt-1">{{ $t['val'] }}</p>
        </div>
        @endforeach
    </div>

    {{-- Filters --}}
    <form method="GET" class="flex flex-wrap gap-3 bg-white rounded-xl border border-slate-200 p-4">
        <input type="text" name="search" value="{{ request('search') }}"
               class="flex-1 min-w-40 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none"
               placeholder="Student name or invoice #...">
        <select name="status" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none">
            <option value="">All Statuses</option>
            @foreach(['pending','partial','paid','overdue'] as $s)
            <option value="{{ $s }}" {{ request('status')==$s?'selected':'' }}>{{ ucfirst($s) }}</option>
            @endforeach
        </select>
        <select name="fee_type_id" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none">
            <option value="">All Fee Types</option>
            @foreach($feeTypes as $ft)
            <option value="{{ $ft->id }}" {{ request('fee_type_id')==$ft->id?'selected':'' }}>{{ $ft->name }}</option>
            @endforeach
        </select>
        @if($campuses->count() > 1)
        <select name="campus_id" aria-label="Campus" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none">
            <option value="">All Campuses</option>
            @foreach($campuses as $campus)
            <option value="{{ $campus->id }}" @selected(request('campus_id') == $campus->id)>{{ $campus->name }}</option>
            @endforeach
        </select>
        @endif
        <button type="submit" class="px-6 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90 transition-opacity">Filter</button>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Student</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Invoice</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Fee Type</th>
                    <th class="text-right px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Amount</th>
                    <th class="text-right px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Paid</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Status</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Due Date</th>
                    <th class="px-5 py-3.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($invoices as $invoice)
                @php
                $badge = ['paid'=>'bg-emerald-50 text-emerald-700 border-emerald-200','partial'=>'bg-blue-50 text-blue-700 border-blue-200','pending'=>'bg-amber-50 text-amber-700 border-amber-200','overdue'=>'bg-red-50 text-red-700 border-red-200'][$invoice->display_status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
                @endphp
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="px-5 py-4">
                        <a href="{{ route('fees.student', $invoice->student) }}" class="font-bold text-slate-900 hover:text-primary">{{ $invoice->student->user->name }}</a>
                        <p class="text-xs text-slate-500">{{ $invoice->student->student_id }}</p>
                    </td>
                    <td class="px-5 py-4 text-slate-600 font-mono text-xs hidden md:table-cell">{{ $invoice->invoice_number }}</td>
                    <td class="px-5 py-4 text-slate-700 hidden md:table-cell">{{ $invoice->title }}</td>
                    <td class="px-5 py-4 text-right font-bold text-slate-900">@money($invoice->net_amount)</td>
                    <td class="px-5 py-4 text-right text-emerald-600 font-bold hidden md:table-cell">@money($invoice->amountPaid())</td>
                    <td class="px-5 py-4">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold border {{ $badge }} capitalize">{{ $invoice->display_status }}</span>
                    </td>
                    <td class="px-5 py-4 text-slate-500 text-xs hidden md:table-cell {{ $invoice->isOverdue() ? 'text-red-600 font-bold' : '' }}">
                        {{ $invoice->due_date->format('M d, Y') }}
                    </td>
                    <td class="px-5 py-4">
                        <a href="{{ route('fees.invoice', $invoice) }}"
                           class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-primary transition-colors inline-flex">
                            <span class="material-symbols-outlined" style="font-size:16px">open_in_new</span>
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-12 text-slate-400">
                        <span class="material-symbols-outlined" style="font-size:36px">receipt_long</span>
                        <p class="mt-2">No invoices found.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        @if($invoices instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="px-5 py-4 border-t border-slate-100">
            {{ $invoices->withQueryString()->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
