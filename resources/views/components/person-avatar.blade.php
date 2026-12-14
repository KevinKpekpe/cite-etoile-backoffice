@props(['path' => null, 'initials' => '', 'online' => false])

<span {{ $attributes->class(['person-avatar', 'person-avatar--photo' => filled($path)]) }} aria-hidden="true">
    @if(filled($path))
        <img class="person-avatar__image" src="{{ Storage::url($path) }}" alt="" decoding="async">
    @else
        {{ $initials }}
    @endif
    @if($online)
        <span class="person-avatar__online"></span>
    @endif
</span>
