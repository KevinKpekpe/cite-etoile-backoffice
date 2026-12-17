<x-layouts.guest title="{{ __('Connexion') }}">
    <form method="POST" action="{{ route('login.store') }}" class="auth-form">
        @csrf
        <x-auth-input name="identifier" :label="__('auth.email_or_customer_number')" type="text" :value="old('identifier')" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="190" required autofocus />
        <div class="form-group">
            <label class="form-label" for="password">
                {{ __('auth.user_password') }} <span class="form-required">*</span>
            </label>
            <div class="password-input-wrap">
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    class="form-control{{ $errors->has('password') ? ' is-invalid' : '' }}"
                    required
                >
                <button
                    class="password-visibility-toggle"
                    type="button"
                    aria-label="{{ __('auth.show_password') }}"
                    aria-pressed="false"
                    aria-controls="password"
                    data-password-visibility-toggle
                    data-show-label="{{ __('auth.show_password') }}"
                    data-hide-label="{{ __('auth.hide_password') }}"
                >
                    <i class="bi bi-eye" aria-hidden="true" data-password-visibility-icon></i>
                </button>
            </div>
            @error('password')<span class="form-error">{{ $message }}</span>@enderror
        </div>

        <div class="auth-actions">
            <label class="form-check">
                <input type="checkbox" name="remember" value="1">
                <span>{{ __('auth.remember_me') }}</span>
            </label>
            <a href="{{ route('password.request') }}">{{ __('auth.forgot_password') }}</a>
        </div>

        <button class="btn btn-primary auth-submit" type="submit">{{ __('auth.sign_in') }}</button>
    </form>
</x-layouts.guest>
