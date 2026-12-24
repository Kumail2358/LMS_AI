@extends('layouts.app')
@section('title', 'Attendance Devices')

@section('content')
<div class="space-y-6">
    <div>
        <a href="{{ route('admin.staff-attendance') }}" class="text-xs text-primary font-bold hover:underline">Back to staff attendance</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">Attendance Devices</h2>
        <p class="text-sm text-slate-500">Staff scan at a ZKTeco device, and their arrival and leaving times fill in by themselves.</p>
    </div>

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <h3 class="font-bold text-slate-900 mb-2">Devices</h3>
                @forelse($devices as $device)
                <div class="flex items-start gap-3 py-3 border-b border-slate-100">
                    <div class="flex-1 min-w-0 text-sm">
                        <p class="font-bold text-slate-900">{{ $device->name }}</p>
                        <p class="text-xs text-slate-500">{{ $device->campus->name }}, serial {{ $device->serial }}</p>
                        <p class="text-xs {{ $device->isOnline() ? 'text-emerald-700' : 'text-amber-700' }}">{{ $device->isOnline() ? 'Connected' : ($device->last_seen_at ? 'Not connected since ' . $device->last_seen_at->format('d M Y, H:i') : 'Has not called yet') }}</p>
                        @if($device->problem)<p class="text-xs text-red-600">{{ $device->problem }}</p>@endif
                    </div>
                    <form method="POST" action="{{ route('admin.staff-devices.destroy', $device) }}" onsubmit="return confirm('Remove this device?')">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-600 font-bold hover:underline">Remove</button></form>
                </div>
                @empty
                <p class="text-sm text-slate-400">No devices yet.</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('admin.staff-devices.store') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
                <div>
                    @csrf
                    <h3 class="font-bold text-slate-900">Add a Device</h3>
                </div>
                <x-field name="name" label="Name" placeholder="Main gate" maxlength="50" required />
                <x-field name="serial" label="Serial number" placeholder="On the device under System Info" maxlength="50" required />
                <x-campus-field :campuses="$campuses" />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Add Device</button>
            </form>

            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm text-sm space-y-2">
                <h3 class="font-bold text-slate-900">On the Device</h3>
                <p>Open the cloud server settings, often under Comm. and named Cloud Server or ADMS. Turn on the domain name and enter:</p>
                <p>Server address: <code class="select-all font-bold">{{ request()->getHost() }}</code><br>Server port: <code class="font-bold">{{ request()->isSecure() ? 80 : request()->getPort() }}</code></p>
                <p class="text-xs text-slate-500">Check the device's date, time and time zone. Scans from before the day you add the device are not used.</p>
            </div>
        </div>

        <div class="space-y-6">
            @if($unknown->isNotEmpty())
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-5 text-sm text-amber-700">
                <h3 class="font-bold mb-1">Numbers Nobody Has</h3>
                <p class="mb-2">These numbers scanned but belong to no one yet. Give them to staff below, and their scans are counted.</p>
                @foreach($unknown as $row)
                <p><strong>{{ $row->number }}</strong>: {{ $row->scans }} scan(s), last on {{ \Illuminate\Support\Carbon::parse($row->last_scan)->format('d M Y, H:i') }}</p>
                @endforeach
            </div>
            @endif

            <form method="POST" action="{{ route('admin.staff-devices.numbers') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <div class="mb-3">
                    @csrf @method('PUT')
                    <h3 class="font-bold text-slate-900">Staff Numbers</h3>
                    <p class="text-xs text-slate-500">The user ID each person has on the device. Use the same number on every device.</p>
                </div>
                @if($errors->numbers->any())<p class="text-red-500 text-xs mb-2">{{ $errors->numbers->first() }}</p>@endif
                @forelse($staff as $person)
                <label class="flex items-center gap-3 py-2 border-b border-slate-100 text-sm">
                    <span class="flex-1 min-w-0"><span class="font-bold text-slate-900">{{ $person->name }}</span> <span class="text-xs text-slate-500">{{ $person->role->name }}</span></span>
                    <input type="text" name="numbers[{{ $person->id }}]" value="{{ old("numbers.{$person->id}", $person->device_number) }}" maxlength="24" class="w-28 bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5 text-sm">
                </label>
                @empty
                <p class="text-sm text-slate-400">No staff accounts yet.</p>
                @endforelse
                @if($staff->isNotEmpty())<button type="submit" class="mt-4 px-6 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Save Numbers</button>@endif
            </form>
        </div>
    </div>
</div>
@endsection
