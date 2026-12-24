{{-- Checkbox list that sends permissions[]. --}}
@props(['selected' => []])
<div>
    <p class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">What this role can do</p>
    <p class="text-xs text-slate-500 mb-2">Tick nothing for guards, drivers and other support staff. They can then be added without an email address.</p>
    <div class="border border-slate-200 rounded-xl divide-y divide-slate-100">
        @foreach(\App\Models\Role::PERMISSIONS as $permission => $label)
        <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-slate-50">
            <input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission, old('permissions', $selected)))
                   class="rounded border-slate-300 text-primary focus:ring-primary">
            <span class="text-sm text-slate-900">{{ $label }}</span>
        </label>
        @endforeach
    </div>
    @error('permissions')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
</div>
