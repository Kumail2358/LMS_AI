@extends('layouts.app')
@section('title', 'Offline Payments')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <a href="{{ route('admin.fees') }}" class="text-xs text-primary font-bold hover:underline">Back to fees</a>
            <h2 class="text-xl font-black text-slate-900 mt-1">Offline Payments</h2>
            <p class="text-sm text-slate-500">Fees taken while there was no internet, once the computer has sent them.</p>
        </div>
        <div class="flex gap-2">
            @foreach(['all' => 'All', 'look' => 'Needs a Look'] as $value => $label)
            <a href="{{ route('admin.fees.offline', ['show' => $value]) }}" class="px-4 py-2.5 border rounded-xl text-sm font-bold {{ $show === $value ? 'bg-primary border-primary text-white' : 'bg-white border-slate-200 text-slate-700 hover:border-primary' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
        @forelse($counters as $counter)
        <div class="px-5 py-4 flex items-center justify-between gap-4 flex-wrap">
            <div>
                <p class="font-bold text-slate-900">{{ $counter->name }} <span class="font-normal text-slate-500">{{ $counter->campus->name }}</span></p>
                <p class="text-xs text-slate-500">Last contact {{ ($counter->last_seen_at ?? $counter->created_at)->format('d M Y, H:i') }}{{ $counter->chooser ? " • chosen by {$counter->chooser->name}" : '' }}</p>
            </div>
            @can('fees.manage')
            <form method="POST" action="{{ route('admin.fees.offline.stop', $counter) }}" onsubmit="return confirm('Stop taking fees offline on this computer?')">
                @csrf @method('DELETE')
                <button type="submit" class="px-4 py-2 border border-slate-200 text-slate-700 rounded-xl text-sm font-bold hover:border-red-600 hover:text-red-600">Stop</button>
            </form>
            @endcan
        </div>
        @empty
        <p class="px-5 py-4 text-sm text-slate-500">No computer takes fees offline yet. On the fee desk's computer, open <a href="{{ route('offline') }}" class="text-primary font-bold hover:underline">Offline Work</a> and choose "Use This Computer".</p>
        @endforelse
    </div>

    @if($waiting)
    <p class="bg-amber-50 border border-amber-200 text-amber-700 rounded-xl px-4 py-3 text-sm">{{ $waiting }} payment(s) need a look. The family has paid and holds a receipt. Money that is on no voucher is not in the Day Book until you put it on one.</p>
    @endif
    @error('payment')<p class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm">{{ $message }}</p>@enderror
    @error('note')<p class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm">{{ $message }}</p>@enderror

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr><th class="px-5 py-3">Receipt</th><th class="px-3 py-3">Student</th><th class="px-3 py-3">Paid for</th><th class="px-3 py-3 text-right">Amount</th><th class="px-5 py-3">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($payments as $payment)
                <tr class="align-top">
                    <td class="px-5 py-3 whitespace-nowrap font-bold">{{ $payment->receipt_number }}<span class="block text-xs font-normal text-slate-500">{{ $payment->taken_on->format('d M Y') }}{{ $payment->taker ? " • {$payment->taker->name}" : '' }}</span></td>
                    <td class="px-3 py-3">
                        @if($payment->student)
                        <a href="{{ route('fees.student', $payment->student) }}" class="text-primary font-bold hover:underline">{{ $payment->student->name }}</a>
                        @else
                        {{ $payment->details['student'] }}
                        @endif
                    </td>
                    <td class="px-3 py-3 text-xs text-slate-500">{{ implode(', ', $payment->details['bills']) }}</td>
                    <td class="px-3 py-3 text-right whitespace-nowrap font-bold">@money($payment->amount)<span class="block text-xs font-normal text-slate-500">{{ \App\Models\Payment::OFFICE_METHODS[$payment->method] }}</span></td>
                    <td class="px-5 py-3 min-w-64">
                        <span class="font-bold {{ $payment->needs_look ? 'text-amber-700' : ($payment->status === 'recorded' ? 'text-emerald-700' : 'text-slate-500') }}">{{ \App\Models\OfflinePayment::STATUSES[$payment->status] }}{{ $payment->needs_look && $payment->status === 'recorded' ? ', needs a look' : '' }}</span>
                        @if($payment->problem)<span class="block text-xs text-slate-500">{{ $payment->problem }}</span>@endif
                        @if($payment->note)<span class="block text-xs text-slate-500">{{ $payment->note }}{{ $payment->handler ? " ({$payment->handler->name}, {$payment->handled_at->format('d M Y')})" : '' }}</span>@endif
                        @if($payment->needs_look && auth()->user()->can('fees.manage'))
                        <div class="space-y-2 mt-2">
                            @if($payment->status === 'review' && $payment->student)
                            <form method="POST" action="{{ route('admin.fees.offline.apply', $payment) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 bg-primary text-white rounded-lg text-xs font-bold hover:opacity-90">Put on Oldest Unpaid Vouchers</button>
                            </form>
                            @endif
                            <form method="POST" action="{{ route('admin.fees.offline.handle', $payment) }}" class="flex gap-2">
                                @csrf
                                <input type="text" name="note" maxlength="255" required placeholder="{{ $payment->status === 'review' ? 'Such as: money given back' : 'What was done' }}" aria-label="What was done" class="flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5 text-xs">
                                <button type="submit" class="px-3 py-1.5 border border-primary text-primary rounded-lg text-xs font-bold hover:bg-primary/5">Handled</button>
                            </form>
                        </div>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-10 text-slate-400">{{ $show === 'look' ? 'Nothing needs a look.' : 'No offline payments yet.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-5 py-3">{{ $payments->links() }}</div>
    </div>
</div>
@endsection
