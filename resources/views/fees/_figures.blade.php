{{-- A table of text and figures. Expects $table (App\Support\FigureTable). --}}
@php
$show = fn ($value) => match (true) {
    is_int($value)   => number_format($value),
    is_float($value) => number_format($value, floor($value) == $value ? 0 : 2),
    default          => $value,
};
// A column is lined up by what its first filled cell holds.
$right = collect($table->head)->keys()->map(function ($column) use ($table) {
    $cell = collect([...$table->rows, ...$table->foot])->map(fn ($row) => $row[$column])->first(fn ($cell) => $cell !== null && $cell !== '');

    return is_int(is_array($cell) ? $cell[0] : $cell) || is_float(is_array($cell) ? $cell[0] : $cell);
});
@endphp
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto print:border-0 print:shadow-none print:overflow-visible">
    <table class="w-full text-sm print:text-xs">
        <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500">
            <tr>@foreach($table->head as $column => $label)<th scope="col" class="px-3 py-3 align-bottom {{ $right[$column] ? 'text-right' : 'text-left' }}">{{ $label }}</th>@endforeach</tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach($table->rows as $row)
            <tr class="hover:bg-slate-50">
                @foreach($row as $column => $cell)
                @php [$value, $url] = is_array($cell) ? $cell : [$cell, null]; @endphp
                <td class="px-3 py-2.5 {{ $right[$column] ? 'text-right whitespace-nowrap' : '' }} {{ is_float($value) && $value < 0 ? 'text-red-600' : '' }}">@if($url)<a href="{{ $url }}" class="text-primary font-bold hover:underline">{{ $show($value) }}</a>@else{{ $show($value) }}@endif</td>
                @endforeach
            </tr>
            @endforeach
        </tbody>
        {{-- Not a table footer, which a browser prints again on every page. --}}
        <tbody class="bg-slate-50 border-t border-slate-200 font-bold text-slate-900">
            @foreach($table->foot as $row)
            <tr>@foreach($row as $column => $value)<td class="px-3 py-3 {{ $right[$column] ? 'text-right whitespace-nowrap' : '' }}">{{ $show($value) }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
</div>
