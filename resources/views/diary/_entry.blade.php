@if($entry->classwork)<p class="text-sm text-slate-600 mt-1 whitespace-pre-line break-words"><strong class="block text-xs text-slate-500">Done in class</strong>{{ $entry->classwork }}</p>@endif
@if($entry->homework)<p class="text-sm text-slate-900 mt-2 whitespace-pre-line break-words"><strong class="block text-xs text-primary">To do at home</strong>{{ $entry->homework }}</p>@endif
