<?php

use App\Models\Customer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function settingsCustomer(): User
{
    test()->seed([RoleSeeder::class, PermissionSeeder::class]);
    $user = User::factory()->create(['must_change_password' => false]);
    $user->roles()->attach(Role::query()->where('name', 'customer')->firstOrFail());
    Customer::factory()->create(['user_id' => $user->id]);

    return $user;
}

it('persists notification preferences across sessions without changing another account', function (bool $enabled) {
    $user = settingsCustomer();
    $other = User::factory()->create();

    $this->actingAs($user)->put(route('portal.settings.update'), [
        'locale' => 'en', 'payment_reminders' => $enabled,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($user->fresh()->portal_notifications)->toBe(['payment_reminders' => $enabled]);
    expect($other->fresh()->portal_notifications)->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'portal.settings.updated']);
    $this->flushSession();
    $this->actingAs($user->fresh())->get(route('portal.settings.index'))
        ->assertViewHas('notifications', ['payment_reminders' => $enabled])
        ->assertDontSee('name="email_receipts"', false)
        ->assertDontSee('name="email_updates"', false);
})->with([true, false]);

it('rejects invalid notification preferences without persisting changes', function () {
    $user = settingsCustomer();

    $this->actingAs($user)->put(route('portal.settings.update'), [
        'locale' => 'en', 'payment_reminders' => 'invalid',
    ])->assertSessionHasErrors('payment_reminders');

    expect($user->fresh()->portal_notifications)->toBeNull();
    $this->assertDatabaseMissing('audit_logs', ['action' => 'portal.settings.updated']);
});

it('protects settings from guests and accounts without portal permission', function () {
    $this->get(route('portal.settings.index'))->assertRedirect(route('login'));
    $this->put(route('portal.settings.update'), ['locale' => 'en'])->assertRedirect(route('login'));
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('portal.settings.index'))->assertForbidden();
    $this->put(route('portal.settings.update'), ['locale' => 'en'])->assertForbidden();
});

it('hides and forbids payment history when the administrator disables it', function () {
    $user = settingsCustomer();
    Setting::query()->updateOrCreate(
        ['setting_group' => 'portal', 'setting_key' => 'show_payment_history'],
        ['value' => 'false', 'value_type' => 'boolean', 'is_public' => false],
    );

    $this->actingAs($user)->get(route('portal.payments.index'))->assertForbidden();
    $this->get(route('portal.settings.index'))
        ->assertViewHas('showPaymentHistory', false)
        ->assertDontSee('href="'.route('portal.payments.index').'"', false);
});

it('blocks profile edits while preserving password changes when profile editing is disabled', function () {
    $user = settingsCustomer();
    Setting::query()->updateOrCreate(
        ['setting_group' => 'portal', 'setting_key' => 'allow_profile_edit'],
        ['value' => '0', 'value_type' => 'boolean', 'is_public' => false],
    );
    $name = $user->customer->first_name;

    $this->actingAs($user)->put(route('portal.profile.update'), [
        'first_name' => 'Changed', 'last_name' => 'Name', 'phone' => '123456',
    ])->assertForbidden();
    expect($user->customer->fresh()->first_name)->toBe($name);
    $this->get(route('portal.profile.edit'))->assertSee('<fieldset disabled>', false);
    $this->from(route('dashboard'))->put(route('portal.profile.password.update'), [
        'current_password' => 'password', 'password' => 'UpdatedPassword456!',
        'password_confirmation' => 'UpdatedPassword456!',
    ])->assertRedirect(route('portal.profile.edit'))->assertSessionHasNoErrors();
    expect(Hash::check('UpdatedPassword456!', $user->fresh()->password))->toBeTrue();
});
