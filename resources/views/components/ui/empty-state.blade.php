@props(['title'=>'Aucune donnée','message'=>'Aucun élément ne correspond à votre recherche.'])
<div {{ $attributes->class('rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center') }}><p class="font-bold text-slate-800">{{ $title }}</p><p class="mt-1 text-sm text-slate-500">{{ $message }}</p>@if(trim($slot)!=='')<div class="mt-4">{{ $slot }}</div>@endif</div>
