@extends('layouts.app')
@section('title', 'Periods and Days')

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.timetable') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to timetable">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <h2 class="text-xl font-black text-slate-900">Periods and Days</h2>
    </div>
    @if($errors->any())<p class="text-red-500 text-sm">{{ $errors->first() }}</p>@endif

    <div class="grid md:grid-cols-3 gap-6 items-start">
        <div class="md:col-span-2 space-y-6">
            @foreach($campuses as $campus)
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <h3 class="font-bold text-slate-900 mb-3">{{ $campus->name }}</h3>
                @forelse($periods[$campus->id] ?? [] as $period)
                <div class="flex items-center gap-2 py-2 border-t border-slate-50">
                    <form method="POST" action="{{ route('admin.timetable.periods.update', $period) }}" class="flex flex-1 items-center gap-2 flex-wrap">
                        @csrf @method('PUT')
                        <input type="text" name="name" aria-label="Name" value="{{ $period->name }}" maxlength="30" required class="flex-1 min-w-28 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                        <input type="time" name="starts_at" aria-label="Starts" value="{{ $period->starts_at }}" required class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                        <input type="time" name="ends_at" aria-label="Ends" value="{{ $period->ends_at }}" required class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                        <span class="w-12 text-xs text-slate-500">{{ $period->is_break ? 'Break' : '' }}</span>
                        <button type="submit" class="text-xs text-primary font-bold hover:underline">Save</button>
                    </form>
                    <form method="POST" action="{{ route('admin.timetable.periods.destroy', $period) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Delete</button>
                    </form>
                </div>
                @empty
                <p class="text-sm text-slate-400">No periods yet.</p>
                @endforelse
            </div>
            @endforeach
        </div>

        <div class="space-y-6">
            <form method="POST" action="{{ route('admin.timetable.periods.store') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
                @csrf
                <h3 class="font-bold text-slate-900">Add Period</h3>
                <x-campus-field :campuses="$campuses" />
                <x-field name="name" label="Name" placeholder="Period 1" maxlength="30" required />
                <div class="grid grid-cols-2 gap-3">
                    <x-field name="starts_at" label="Starts" type="time" required />
                    <x-field name="ends_at" label="Ends" type="time" required />
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_break" value="1" @checked(old('is_break')) class="rounded border-slate-300 text-primary focus:ring-primary"> This is a break</label>
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Add Period</button>
            </form>

            <form method="POST" action="{{ route('admin.timetable.days') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-2">
                @csrf @method('PUT')
                <h3 class="font-bold text-slate-900">School Days</h3>
                @foreach(\App\Models\Lesson::DAYS as $day => $name)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="days[]" value="{{ $day }}" @checked(isset($days[$day])) class="rounded border-slate-300 text-primary focus:ring-primary"> {{ $name }}</label>
                @endforeach
                <button type="submit" class="w-full py-2.5 border border-primary text-primary rounded-xl font-bold text-sm hover:bg-primary/5">Save Days</button>
            </form>
        </div>
    </div>
</div>
@endsection
