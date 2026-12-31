@extends('layouts.app')
@section('title', 'Import the Fee Workbooks')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.students.import') }}" class="text-xs text-primary font-bold hover:underline">Back to import</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">Import the Fee Workbooks</h2>
        <p class="text-sm text-slate-500">Adds the students, parents, classes, fees and this year's receipts from the office's Excel files.</p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5">
        <form method="POST" action="{{ route('admin.students.workbooks.check') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <x-campus-field :campuses="$campuses" />
            @foreach([
                'school_sheet' => ['The School Sheet *', 'The class sheets M1 to X, and RectData with every receipt.'],
                'collection'   => ['Collection workbook *', 'The GR register, such as GR202627.'],
                'details'      => ['Student data sheet', 'Optional. An older GR register. It only fills in what the current register leaves empty.'],
            ] as $name => [$label, $help])
            <div>
                <label for="{{ $name }}" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">{{ $label }}</label>
                <input id="{{ $name }}" type="file" name="{{ $name }}" accept=".xlsx" aria-describedby="{{ $name }}-help" @required($name !== 'details') class="w-full text-sm">
                <p id="{{ $name }}-help" class="text-xs text-slate-500 mt-1">{{ $help }}</p>
            </div>
            @endforeach
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Check the Workbooks</button>
            <p class="text-xs text-slate-500">Nothing is saved yet. The next page shows the totals to compare with your sheets. Reading the files can take half a minute.</p>
        </form>
    </div>
</div>
@endsection
