<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

class SettingController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $customer = $user->customer;

        $settingsQuery = Setting::query()->where('setting_group', 'portal')->pluck('value', 'setting_key');
        $currentLocale = App::getLocale();

        $notifications = $user->portal_notifications ?? ['payment_reminders' => true];

        return view('portal.settings.index', [
            'user' => $user,
            'customer' => $customer,
            'currentLocale' => $currentLocale,
            'allowProfileEdit' => filter_var($settingsQuery->get('allow_profile_edit', '1'), FILTER_VALIDATE_BOOLEAN),
            'showPaymentHistory' => filter_var($settingsQuery->get('show_payment_history', '1'), FILTER_VALIDATE_BOOLEAN),
            'notifications' => $notifications,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', 'in:fr,en'],
            'payment_reminders' => ['nullable', 'boolean'],
            'construction_updates' => ['sometimes', 'boolean'],
        ]);

        $notifications = [...($request->user()->portal_notifications ?? []), 'payment_reminders' => $request->boolean('payment_reminders')];
        if ($request->has('construction_updates')) {
            $notifications['construction_updates'] = $request->boolean('construction_updates');
        }
        $request->user()->update([
            'locale' => $validated['locale'],
            'portal_notifications' => $notifications,
        ]);
        session(['locale' => $validated['locale']]);
        App::setLocale($validated['locale']);

        AuditLog::query()->create([
            'user_id' => $request->user()->id,
            'action' => 'portal.settings.updated',
            'entity_type' => $request->user()::class,
            'entity_id' => $request->user()->id,
            'new_values' => [
                'locale' => $validated['locale'],
                'notifications' => $notifications,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('status', __('Vos préférences ont été mises à jour avec succès.'));
    }
}
