<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->ensureIsNotRateLimited();
        $identifier = trim((string) $request->string('identifier'));
        $password = (string) $request->string('password');
        $credentials = ['password' => $password, 'status' => 'active'];

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $credentials['email'] = $identifier;
            $credentials[] = fn (Builder $query): Builder => $query->where(fn (Builder $accounts): Builder => $accounts
                ->whereDoesntHave('roles', fn (Builder $roles): Builder => $roles->where('name', 'customer'))
                ->orWhereHas('customer'));
        } else {
            $credentials[] = fn (Builder $query): Builder => $query
                ->whereHas('customer')
                ->where(fn (Builder $identifiers): Builder => $identifiers
                    ->where('username', strtolower($identifier))
                    ->orWhereHas('customer', fn (Builder $customerQuery): Builder => $customerQuery->where('customer_number', $identifier)))
                ->whereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery->where('name', 'customer'))
                ->whereDoesntHave('roles', fn (Builder $roleQuery): Builder => $roleQuery->where('name', '!=', 'customer'));
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($request->throttleKey(), 60);
            throw ValidationException::withMessages(['identifier' => __('Identifiants incorrects ou compte indisponible.')]);
        }

        RateLimiter::clear($request->throttleKey());
        $request->session()->regenerate();

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();

        if ($user->hasTwoFactorAuthenticationEnabled()) {
            $request->session()->put('auth.two_factor_pending', true);

            return redirect()->route('two-factor.challenge');
        }

        if ($user->must_change_password || $user->must_change_username) {
            return redirect()->route('password.change');
        }

        return redirect()->intended($user->hasRole('customer') ? route('portal.dashboard') : route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($endpoint = $request->session()->get('push_endpoint')) {
            $request->user()->deletePushSubscription($endpoint);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
