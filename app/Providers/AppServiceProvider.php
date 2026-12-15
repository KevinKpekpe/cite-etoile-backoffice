<?php

namespace App\Providers;

use App\Models\User;
use App\Services\SettingService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Gate::define('roles.manage', fn (User $user): bool => $user->hasRole('super_admin'));
        Gate::define('portal.payments.view', fn (User $user): bool => $user->hasPermission('portal.view')
            && app(SettingService::class)->boolean('portal', 'show_payment_history', true));
        Gate::define('portal.profile.update', fn (User $user): bool => $user->hasPermission('profile.update')
            && app(SettingService::class)->boolean('portal', 'allow_profile_edit', true));
        Gate::define('portal.view', fn (User $user): bool => $user->hasPermission('portal.view') && $user->customer()->exists());

        Gate::before(fn (User $user): ?bool => $user->hasRole('super_admin') ? true : null);

        foreach (['dashboard.view', 'customers.view', 'customers.create', 'customers.update', 'customers.delete', 'customers.restore', 'customers.force_delete',
            'plots.view', 'plots.manage', 'plots.restore', 'plots.force_delete', 'payment_plans.view', 'payment_plans.manage', 'payment_plans.restore', 'payment_plans.force_delete',
            'subscriptions.view', 'subscriptions.create', 'subscriptions.update', 'subscriptions.cancel', 'installments.view',
            'installments.manage', 'payments.view', 'payments.create', 'payments.cancel', 'receipts.view',
            'receipts.download', 'reports.view', 'audit_logs.view', 'users.manage', 'users.delete', 'users.force_delete', 'settings.manage',
            'profile.view', 'profile.update', 'documents.view', 'documents.download'] as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
