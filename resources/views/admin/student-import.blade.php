@extends('layouts.app')
@section('title', 'Import Students')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.students') }}" class="text-xs text-primary font-bold hover:underline">Back to students</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">Import Students</h2>
        @if(Gate::check('academics.manage') && Gate::check('fees.manage'))
        <p class="text-sm text-slate-600 mt-1">Do you keep the fees in The School Sheet and the Collection workbook? <a href="{{ route('admin.students.workbooks') }}" class="text-primary font-bold hover:underline">Import both workbooks</a> with their receipts.</p>
        @endif
    </div>

    @if(session('import_errors'))
    <div class="bg-red-50 border border-red-200 text-red-800 rounded-xl px-4 py-3 text-sm">
        <p class="font-semibold mb-1">Nothing was imported. Fix these in the file and upload it again:</p>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach(session('import_errors') as $error)<li>{{ $error }}</li>@endforeach
        </ul>
        @if(session('import_error_count') > count(session('import_errors')))
        <p class="mt-1">And {{ session('import_error_count') - count(session('import_errors')) }} more.</p>
        @endif
    </div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
        <ol class="list-decimal list-inside text-sm text-slate-700 space-y-1.5">
            <li><a href="{{ route('admin.students.import.template') }}" class="text-primary font-bold hover:underline">Download the template</a> and add one student per row, up to {{ number_format(\App\Services\StudentImport::MAX_ROWS) }}.</li>
            <li>Only the student's name and grade are required. The grade must match a name under Grade Levels.</li>
            <li>Children with the same parent email or phone are joined as brothers and sisters.</li>
        </ol>

        <form method="POST" action="{{ route('admin.students.import.store') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <x-campus-field :campuses="$campuses" />
            <div>
                <label for="file" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Excel or CSV file *</label>
                <input id="file" type="file" name="file" accept=".xlsx,.csv" required class="w-full text-sm">
            </div>
            <p class="text-xs text-slate-500">No emails are sent. When you are ready, invite people from the Users page.</p>
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Import</button>
        </form>
    </div>
</div>
@endsection
