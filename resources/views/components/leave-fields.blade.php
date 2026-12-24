{{-- The fields for asking for or recording leave. --}}
@props(['types'])
<x-field name="leave_type_id" label="Kind of leave" :options="$types" required />
<x-field name="from_date" label="First day" type="date" :value="today()->toDateString()" required />
<x-field name="to_date" label="Last day" type="date" :value="today()->toDateString()" required />
<label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_half_day" value="1" @checked(old('is_half_day')) class="rounded border-slate-300 text-primary focus:ring-primary"> Only half a day</label>
<x-field name="reason" label="Reason" maxlength="500" />
