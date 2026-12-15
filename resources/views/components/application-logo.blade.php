@props(['width' => 160, 'height' => 48, 'static' => false])

@php
    $logoPath = $static ? '' : app(\App\Services\SettingService::class)->value('company', 'logo');
    $hasCustomLogo = str_starts_with($logoPath, 'branding/') && \Illuminate\Support\Facades\Storage::disk('public')->exists($logoPath);
@endphp

@if ($hasCustomLogo)
    <img src="{{ route('branding.logo') }}" alt="Cité Étoile du Monde" width="{{ $width }}" height="{{ $height }}" style="width: {{ $width }}px; height: {{ $height }}px; max-width: 100%; object-fit: contain; background: transparent; padding: 4px; flex-shrink: 1;">
@else
    <div class="app-brand__logo" role="img" aria-label="Cité Étoile du Monde"
        style="width: var(--brand-logo-width, {{ $width }}px); height: var(--brand-logo-height, {{ $height }}px); max-width: 100%; margin-inline: auto;
        background: linear-gradient(90deg, #e8ba55 36.2%, var(--brand-logo-text, var(--app-text, #1e2633)) 36.2%);
        mask: url('{{ asset('images/cite-etoile-logo-v1.png') }}') var(--brand-logo-position, center) / var(--brand-logo-size, contain) no-repeat;"></div>
@endif
