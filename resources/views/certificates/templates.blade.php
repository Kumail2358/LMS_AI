@extends('layouts.app')
@section('title', 'Certificate Templates')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.certificates') }}" class="text-xs text-primary font-bold hover:underline">Back to certificates</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">Certificate Templates</h2>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm text-sm space-y-2">
        <p>Words in {curly brackets} are filled in from the student's record. Write anything else that changes each time in [square brackets], and the office must fill it in before issuing.</p>
        <p class="text-xs text-slate-500">@foreach(\App\Models\CertificateTemplate::PLACEHOLDERS as $key => $label)<span class="inline-block mr-3"><code class="text-slate-900">{{ '{' . $key . '}' }}</code> {{ $label }}</span> @endforeach</p>
    </div>

    @foreach([...$templates, null] as $template)
    @php
    $bagName = $template ? "template{$template->id}" : 'newTemplate';
    $bag     = $errors->getBag($bagName);
    $tried   = $bag->any();
    @endphp
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <form method="POST" action="{{ $template ? route('admin.certificates.templates.update', $template) : route('admin.certificates.templates.store') }}" class="space-y-3">
            <div>
                @csrf
                @if($template)@method('PUT')@endif
                <input type="text" name="title" value="{{ $tried ? old('title') : $template?->title }}" maxlength="100" required placeholder="New template title" aria-label="Title" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-bold">
            </div>
            <textarea name="body" rows="{{ $template ? 11 : 4 }}" maxlength="4000" required placeholder="Wording" aria-label="Wording" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm leading-relaxed">{{ $tried ? old('body') : $template?->body }}</textarea>
            @if($tried)<p class="text-red-500 text-xs">{{ $bag->first() }}</p>@endif
            <button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">{{ $template ? 'Save' : 'Add Template' }}</button>
        </form>
        @if($template)
        <form method="POST" action="{{ route('admin.certificates.templates.destroy', $template) }}" class="mt-3" onsubmit="return confirm('Delete this template?')">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-600 font-bold hover:underline">Delete</button></form>
        @endif
    </div>
    @endforeach
</div>
@endsection
