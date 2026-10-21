@props(['width' => 160, 'height' => 48])
<img src="{{ route('branding.logo') }}" alt="Cité Étoile du Monde" width="{{ $width }}" height="{{ $height }}" style="width: {{ $width }}px; height: {{ $height }}px; max-width: 100%; object-fit: contain; background: #fff; border-radius: 6px; padding: 4px; flex-shrink: 1;">
