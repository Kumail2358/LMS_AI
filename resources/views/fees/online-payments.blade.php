@extends('layouts.app')
@section('title', 'Online Payments')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <a href="{{ route('admin.fees') }}" class="text-xs text-primary font-bold hover:underline">Back to fees</a>
            <h2 class="text-xl font-black text-slate-900 mt-1">Online Payments</h2>
            <p class="text-sm text-slate-500">{{ $school->takesOneBill() ? 'Parents can pay challans with 1BILL.' : '1BILL is off.' }}</p>
        </div>
        <form method="GET" class="flex gap-2">
            <select name="status" aria-label="Status" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 pr-9 text-sm">
                <option value="">All</option>
                @foreach(\App\Models\OnlinePayment::STATUSES as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
            </select>
            <button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Show</button>
        </form>
    </div>

    @if($waiting)
    <p class="bg-amber-50 border border-amber-200 text-amber-700 rounded-xl px-4 py-3 text-sm">{{ $waiting }} payment(s) need a look. The family has paid, but the money did not fit the challan. Give it back, or record it on another challan, then mark it as handled.</p>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr><th class="px-5 py-3">Paid</th><th class="px-3 py-3">1BILL number</th><th class="px-3 py-3">Student</th><th class="px-3 py-3 text-right">Amount</th><th class="px-5 py-3">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($payments as $payment)
                @php $bag = $errors->getBag("payment{$payment->id}"); @endphp
                <tr class="align-top">
                    <td class="px-5 py-3 whitespace-nowrap">{{ $payment->paid_at->format('d M Y, H:i') }}<span class="block text-xs text-slate-500">{{ collect([$payment->bank, $payment->bank_reference])->filter()->implode(' • ') }}</span></td>
                    <td class="px-3 py-3 whitespace-nowrap">{{ $payment->reference }}</td>
                    <td class="px-3 py-3">
                        @if($payment->invoice)
                        <a href="{{ route('fees.invoice', $payment->invoice) }}" class="text-primary font-bold hover:underline">{{ $payment->invoice->student->name }}</a>
                        <span class="block text-xs text-slate-500">{{ $payment->invoice->title }}</span>
                        @else
                        <span class="text-slate-400">Unknown</span>
                        @endif
                    </td>
                    <td class="px-3 py-3 text-right whitespace-nowrap font-bold">@money($payment->amount)</td>
                    <td class="px-5 py-3 min-w-56">
                        <span class="font-bold {{ ['matched' => 'text-emerald-700', 'review' => 'text-amber-700'][$payment->status] ?? 'text-slate-500' }}">{{ \App\Models\OnlinePayment::STATUSES[$payment->status] }}</span>
                        @if($payment->problem)<span class="block text-xs text-slate-500">{{ $payment->problem }}</span>@endif
                        @if($payment->status === 'handled')<span class="block text-xs text-slate-500">{{ $payment->note }}{{ $payment->handler ? " ({$payment->handler->name}, {$payment->handled_at->format('d M Y')})" : '' }}</span>@endif
                        @if($payment->status === 'review' && auth()->user()->can('fees.manage'))
                        <form method="POST" action="{{ route('admin.fees.online.handle', $payment) }}" class="flex gap-2 mt-2">
                            @csrf
                            <input type="text" name="note" maxlength="255" required placeholder="What was done" aria-label="What was done" class="flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5 text-xs">
                            <button type="submit" class="px-3 py-1.5 border border-primary text-primary rounded-lg text-xs font-bold hover:bg-primary/5">Handled</button>
                        </form>
                        @if($bag->any())<p class="text-red-500 text-xs mt-1">{{ $bag->first() }}</p>@endif
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-10 text-slate-400">No online payments{{ request('status') ? ' with this status' : ' yet' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-5 py-3">{{ $payments->links() }}</div>
    </div>

    @can('settings.manage')
    <form method="POST" action="{{ route('admin.fees.online.settings') }}" class="max-w-2xl bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4" autocomplete="off">
        <div>
            @csrf @method('PUT')
            <h3 class="font-bold text-slate-900">1BILL Connection</h3>
            <p class="text-xs text-slate-500 mt-1">Your payment partner gives you the number and the secret. Leave the number empty to turn 1BILL off.</p>
        </div>
        <x-field name="onebill_prefix" label="First 10 digits of your 1BILL numbers" :value="$school->onebill_prefix" inputmode="numeric" maxlength="10" />
        <x-field name="onebill_secret" label="Signing secret" type="password" autocomplete="new-password" :placeholder="$school->onebill_secret ? 'Saved. Leave empty to keep it.' : ''" />
        <div class="text-sm">
            <p class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Address to give your partner</p>
            <code class="block bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs break-all">{{ url("/api/1bill/{$school->id}") }}</code>
        </div>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save</button>
    </form>
    @endcan
</div>
@endsection
