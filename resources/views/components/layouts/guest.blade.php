<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __($title ?? 'Connexion') }} — Cité Étoile du Monde</title>
    <script>
        (() => {
            const theme = localStorage.getItem('cite-etoile-theme') ?? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.dataset.theme = theme;
            document.documentElement.dataset.bsTheme = theme;
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <main class="auth-page">
        <div class="auth-card">
            <form method="POST" action="{{ route('locale.update') }}" class="mb-3 text-end" aria-label="{{ __('ui.language') }}">
                @csrf
                <label class="visually-hidden" for="guest-language">{{ __('ui.language') }}</label>
                <select id="guest-language" class="form-select form-select-sm d-inline-block" style="appearance: none; background-image: none; width: 36px; height: 36px; padding: 0; text-align: center; cursor: pointer;" name="locale" data-auto-submit>
                    <option value="fr" aria-label="Français" @selected(app()->getLocale() === 'fr')>🇫🇷</option>
                    <option value="en" aria-label="English" @selected(app()->getLocale() === 'en')>🇬🇧</option>
                </select>
            </form>
            <div class="auth-brand">
                <x-application-logo :width="240" :height="80" />
            </div>

            <h1 class="auth-title">{{ __($title ?? 'Connexion') }}</h1>
            <p class="auth-subtitle">{{ __('auth.access_description') }}</p>

            @if (session('status'))
                <div class="auth-notice auth-notice--success" role="status">
                    <i class="bi bi-check-circle" aria-hidden="true"></i>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            {{ $slot }}

            <footer class="auth-footer">
                {{ __("Cité Étoile du Monde · MJIC Immobilier SARL") }}
            </footer>
        </div>
    </main>
</body>
</html>
