@extends('layouts.app')
@section('title', 'Parent Messages')

@section('content')
@php $colors = ['queued' => 'text-slate-600', 'sending' => 'text-slate-600', 'sent' => 'text-emerald-700', 'delivered' => 'text-emerald-700', 'read' => 'text-emerald-700', 'failed' => 'text-red-600', 'skipped' => 'text-amber-700']; @endphp
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">Parent Messages</h2>
        <p class="text-sm text-slate-500">Every message shows in the app. {{ $channels ? 'It can also go out by ' . implode(' and ', $channels) . '.' : 'Email and WhatsApp are not connected yet, so nothing is sent outside the app.' }}</p>
    </div>

    <div class="grid md:grid-cols-3 gap-6 items-start">
        <form method="POST" action="{{ route('admin.messages.store') }}" class="md:col-span-2 bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            @csrf
            <input type="hidden" name="form_id" value="{{ \Illuminate\Support\Str::uuid() }}">
            <h3 class="font-bold text-slate-900">Send a Message</h3>
            <div class="grid sm:grid-cols-3 gap-4">
                <x-field name="audience" label="To" :options="$audiences" :value="request('audience')" required />
                <x-field name="grade_level_id" label="Class" placeholder="All classes" :options="$gradeLevels->pluck('name', 'id')" :value="request('grade_level_id')" />
                @if($campuses->count() > 1)<x-field name="campus_id" label="Campus" placeholder="All campuses" :options="$campuses->pluck('name', 'id')" :value="request('campus_id')" />@endif
            </div>
            <x-field name="title" label="Title" maxlength="150" required />
            <div>
                <label for="field-body" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Message *</label>
                <textarea id="field-body" name="body" rows="5" maxlength="1000" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">{{ old('body') }}</textarea>
                <p class="text-xs text-slate-500 mt-1">You can write {student}, {class} and {due}. Each parent sees their own child's name, class and overdue fees.</p>
                @error('body')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="flex items-center justify-between gap-4 flex-wrap">
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-2 text-slate-500"><input type="checkbox" checked disabled class="rounded border-slate-300"> In the app</label>
                    @foreach($channels as $key => $label)
                    <label class="flex items-center gap-2"><input type="checkbox" name="channels[]" value="{{ $key }}" @checked(in_array($key, old('channels', []))) class="rounded border-slate-300 text-primary focus:ring-primary"> {{ $label }}</label>
                    @endforeach
                </div>
                <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Send Message</button>
            </div>
        </form>

        <form method="POST" action="{{ route('admin.messages.alerts') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3">
            @csrf @method('PUT')
            <h3 class="font-bold text-slate-900">Automatic Alerts</h3>
            @if(!$channels)
            <p class="text-sm text-slate-500">These show in the app. Connect email or WhatsApp to send them outside it too.</p>
            @else
            <p class="text-xs text-slate-500">These always show in the app. Tick where else to send them.</p>
            @foreach(\App\Services\Messenger::ALERTS as $type => $name)
            @continue($type === 'homework' && auth()->user()->cannot('feature', 'homework'))
            <div class="flex items-center justify-between gap-3 text-sm border-t border-slate-50 pt-3">
                <span class="font-bold text-slate-900">{{ $name }}</span>
                <span class="flex gap-3">
                    @foreach($channels as $key => $label)
                    <label class="flex items-center gap-1.5"><input type="checkbox" name="alerts[{{ $type }}][]" value="{{ $key }}" @checked(in_array($key, $alerts[$type] ?? [])) class="rounded border-slate-300 text-primary focus:ring-primary"> {{ $label }}</label>
                    @endforeach
                </span>
            </div>
            @endforeach
            <button type="submit" class="w-full py-2.5 border border-primary text-primary rounded-xl font-bold text-sm hover:bg-primary/5">Save Alerts</button>
            @endif
        </form>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <div class="flex items-center gap-4 px-5 py-4 flex-wrap">
            <h3 class="font-bold text-slate-900 flex-1">Sent Outside the App</h3>
            @foreach(['' => 'All'] + \App\Models\MessageDelivery::STATUSES as $status => $label)
            <a href="{{ route('admin.messages', array_filter(['status' => $status])) }}" class="text-xs font-bold {{ (string) request('status') === (string) $status ? 'text-primary underline' : 'text-slate-500 hover:text-primary' }}">{{ $label }}</a>
            @endforeach
        </div>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-y border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr><th class="px-5 py-3">Person</th><th class="px-5 py-3">Message</th><th class="px-5 py-3">By</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Time</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($deliveries as $delivery)
                <tr class="align-top">
                    <td class="px-5 py-3"><strong class="text-slate-900">{{ $delivery->user?->name ?? 'Deleted account' }}</strong><span class="block text-xs text-slate-500">{{ $delivery->address }}</span></td>
                    <td class="px-5 py-3"><span class="text-slate-900">{{ $delivery->title }}</span><span class="block text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($delivery->body, 80) }}</span></td>
                    <td class="px-5 py-3 text-slate-600">{{ $channels[$delivery->channel] ?? ucfirst($delivery->channel) }}</td>
                    <td class="px-5 py-3 font-bold {{ $colors[$delivery->status] }}">{{ \App\Models\MessageDelivery::STATUSES[$delivery->status] }}
                        @if($delivery->error)<span class="block text-xs font-normal text-slate-500 max-w-64">{{ $delivery->error }}</span>@endif
                        @if($delivery->status === 'failed')
                        <form method="POST" action="{{ route('admin.messages.retry', $delivery) }}">@csrf<button type="submit" class="text-xs text-primary font-bold hover:underline">Send Again</button></form>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-xs text-slate-500 whitespace-nowrap">{{ ($delivery->sent_at ?? $delivery->created_at)->timezone(auth()->user()->institution->timezone)->format('d M Y, H:i') }}</td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-10 text-slate-400">Nothing here yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-5 py-3">{{ $deliveries->links() }}</div>
    </div>
</div>
@endsection
