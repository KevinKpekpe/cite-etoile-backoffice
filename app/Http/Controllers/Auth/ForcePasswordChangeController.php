<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\CustomerUsername;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ForcePasswordChangeController extends Controller
{
    /**
     * Display the force password change view.
     */
    public function show(Request $request): View
    {
        return view('auth.change-password');
    }

    /**
     * Process the password change.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $rules = [
            'password' => ['required', 'confirmed', Password::defaults()],
        ];

        if ($user->must_change_username) {
            $request->merge(['username' => $request->string('username')->trim()->lower()->toString()]);
            $rules['username'] = ['required', ...CustomerUsername::rules($user)];
        }

        $validated = $request->validate($rules, ['username.unique' => __('auth.username_taken'), 'username.regex' => __('auth.username_format')]);

        $user->update([
            ...($user->must_change_username ? ['username' => $validated['username'], 'must_change_username' => false] : []),
            'password' => Hash::make($request->string('password')),
            'must_change_password' => false,
        ]);

        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => 'user.password_changed_initial',
            'entity_type' => get_class($user),
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        if ($user->hasRole('customer')) {
            $request->session()->forget('url.intended');

            return redirect()->route('portal.dashboard')->with('status', __('Votre mot de passe a été mis à jour avec succès. Bienvenue !'));
        }

        return redirect()->intended(route('dashboard'))->with('status', __('Votre mot de passe a été mis à jour avec succès. Bienvenue !'));
    }
}
