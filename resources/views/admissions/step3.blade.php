@extends('layouts.guest')
@section('title', 'Apply for Admission — Step 3')

@section('content')
<div class="space-y-6">
    <div class="text-center">
        <div class="size-16 bg-primary rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg shadow-primary/30">
            <span class="material-symbols-outlined text-white" style="font-size:32px">upload_file</span>
        </div>
        <h1 class="text-2xl font-black text-slate-900">Documents & Review</h1>
        <p class="text-sm text-slate-500 mt-1">Step 3 of 3 — Upload & Submit</p>
    </div>

    <div class="flex items-center gap-2">
        <div class="flex-1 h-2 bg-primary rounded-full"></div>
        <div class="flex-1 h-2 bg-primary rounded-full"></div>
        <div class="flex-1 h-2 bg-primary rounded-full"></div>
    </div>

    {{-- Summary box --}}
    <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-1">
        <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Application Summary</p>
        <p class="text-sm font-bold text-slate-900">{{ $admission->full_name }}</p>
        <p class="text-xs text-slate-600">{{ $admission->email }}</p>
        <p class="text-xs text-slate-600">Grade: {{ $admission->gradeLevel?->name }}</p>
    </div>

    <form method="POST" action="{{ route('admissions.step3.post', $admission) }}" enctype="multipart/form-data" class="space-y-5">
        @csrf

        {{-- Document uploads --}}
        <div class="space-y-3">
            <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Documents (upload at least one)</p>

            @php
            $docs = [
                ['key'=>'birth_certificate','label'=>'Birth Certificate'],
                ['key'=>'previous_report_card','label'=>'Previous Report Card'],
                ['key'=>'vaccination_record','label'=>'Vaccination / Health Record'],
            ];
            @endphp

            @foreach($docs as $doc)
            <label class="block border-2 border-dashed border-slate-200 rounded-xl p-4 cursor-pointer hover:border-primary transition-colors group">
                <input type="file" name="documents[{{ $doc['key'] }}]" class="hidden" accept=".pdf,.jpg,.jpeg,.png"
                       onchange="this.parentElement.querySelector('[data-file-name]').textContent = this.files[0]?.name ?? 'Upload'">
                <div class="flex items-center gap-3">
                    <div class="size-9 rounded-lg bg-primary/10 flex items-center justify-center group-hover:bg-primary/20 transition-colors">
                        <span class="material-symbols-outlined text-primary" style="font-size:18px">description</span>
                    </div>
                    <div>
                        <p class="text-sm font-bold text-slate-900">{{ $doc['label'] }}</p>
                        <p class="text-xs text-slate-500">PDF, JPG or PNG (max 5MB)</p>
                    </div>
                    <span data-file-name class="ml-auto text-xs font-bold text-primary truncate max-w-32">Upload</span>
                </div>
            </label>
            @endforeach
        </div>

        {{-- Terms --}}
        <label class="flex items-start gap-3 cursor-pointer">
            <input type="checkbox" name="agree_terms" value="1" class="mt-1 rounded border-slate-300 text-primary focus:ring-primary" required>
            <span class="text-xs text-slate-600">I confirm that all information provided is accurate. I agree to the school's terms and conditions and privacy policy.</span>
        </label>

        <div class="flex gap-3">
            <a href="{{ route('admissions.step2', $admission) }}"
               class="flex-1 py-3.5 border border-primary text-primary rounded-xl font-bold text-sm text-center hover:bg-primary/5 transition-colors">
                Back
            </a>
            <button type="submit"
                    class="flex-1 bg-primary text-white rounded-xl py-3.5 font-bold text-sm shadow-lg shadow-primary/30 hover:bg-primary-light transition-colors flex items-center justify-center gap-2">
                <span class="material-symbols-outlined" style="font-size:18px">send</span>
                Submit Application
            </button>
        </div>
    </form>
</div>
@endsection
