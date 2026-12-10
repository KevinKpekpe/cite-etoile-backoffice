<?php

use App\Models\Customer;
use App\Models\IdentityChangeRequest;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
});

function identityUser(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('submits only the connected customer identity without changing it immediately', function () {
    $user = identityUser('customer');
    $customer = Customer::factory()->for($user)->create();
    $other = Customer::factory()->create();
    $original = $customer->only(IdentityChangeRequest::FIELDS);

    $this->actingAs($user)->post(route('portal.identity-changes.store'), [
        ...$original, 'first_name' => 'Corrected', 'reason' => 'Correction',
        'customer_id' => $other->id, 'status' => 'approved', 'reviewed_by' => $user->id,
    ])->assertRedirect(route('portal.profile.edit'))->assertSessionHasNoErrors();

    $change = $customer->identityChangeRequests()->sole();
    expect($change->status)->toBe('pending')->and($change->reviewed_by)->toBeNull();
    expect($customer->fresh()->only(IdentityChangeRequest::FIELDS))->toBe($original);
    $this->assertDatabaseHas('audit_logs', ['action' => 'identity_change.requested', 'entity_id' => $change->id]);
    $this->get(route('portal.profile.edit'))->assertSee('Corrected');
    $this->actingAs(identityUser('admin'))->get(route('customers.show', $customer))->assertSee('Corrected');
});

it('rejects duplicate pending requests and unchanged identities', function () {
    $user = identityUser('customer');
    $customer = Customer::factory()->for($user)->create();
    $payload = [...$customer->only(IdentityChangeRequest::FIELDS), 'reason' => 'Correction'];
    $this->actingAs($user)->post(route('portal.identity-changes.store'), $payload)->assertSessionHasErrors('reason');
    $this->assertDatabaseCount('identity_change_requests', 0);
    IdentityChangeRequest::factory()->for($customer)->create(['requested_by' => $user->id]);

    $this->post(route('portal.identity-changes.store'), [...$payload, 'first_name' => 'New'])->assertSessionHasErrors('reason');
    $this->assertDatabaseCount('identity_change_requests', 1);
});

it('approves once and synchronizes the customer and login identity', function () {
    $user = identityUser('customer');
    $customer = Customer::factory()->for($user)->create();
    $change = IdentityChangeRequest::factory()->for($customer)->create(['requested_by' => $user->id]);
    $admin = identityUser('admin');
    $url = route('customers.identity-changes.update', [$customer, $change]);

    $this->actingAs($admin)->patch($url, ['decision' => 'approved'])->assertRedirect()->assertSessionHasNoErrors();

    expect($customer->fresh()->first_name)->toBe('Corrected');
    expect($user->fresh()->first_name)->toBe('Corrected');
    expect($change->fresh()->status)->toBe('approved');
    $this->assertDatabaseHas('identity_change_requests', ['id' => $change->id, 'reviewed_by' => $admin->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'customer.identity_updated', 'entity_id' => $customer->id]);
    $this->patch($url, ['decision' => 'rejected', 'review_note' => 'Again'])->assertConflict();
    expect($change->fresh()->status)->toBe('approved');
});

it('requires a rejection reason and preserves the identity when rejecting', function () {
    $change = IdentityChangeRequest::factory()->create();
    $original = $change->customer->only(IdentityChangeRequest::FIELDS);
    $url = route('customers.identity-changes.update', [$change->customer, $change]);
    $this->actingAs(identityUser('admin'))->patch($url, ['decision' => 'rejected'])->assertSessionHasErrors('review_note');
    expect($change->fresh()->status)->toBe('pending');

    $this->patch($url, ['decision' => 'rejected', 'review_note' => 'Justificatif nécessaire'])->assertRedirect()->assertSessionHasNoErrors();

    expect($change->fresh()->status)->toBe('rejected');
    expect($change->customer->fresh()->only(IdentityChangeRequest::FIELDS))->toBe($original);
    $this->assertDatabaseHas('audit_logs', ['action' => 'identity_change.rejected', 'entity_id' => $change->id]);
});

it('refuses stale approvals without overwriting a later staff correction', function () {
    $change = IdentityChangeRequest::factory()->create();
    $change->customer->update(['first_name' => 'Staff correction']);

    $this->actingAs(identityUser('admin'))->patch(route('customers.identity-changes.update', [$change->customer, $change]), ['decision' => 'approved'])
        ->assertSessionHasErrors('decision');

    expect($change->fresh()->status)->toBe('pending');
    expect($change->customer->fresh()->first_name)->toBe('Staff correction');
    $this->assertDatabaseMissing('audit_logs', ['action' => 'customer.identity_updated']);
});

it('protects reviews from clients and mismatched customer identifiers', function () {
    $user = identityUser('customer');
    $customer = Customer::factory()->for($user)->create();
    $change = IdentityChangeRequest::factory()->create();
    $this->actingAs($user)->patch(route('customers.identity-changes.update', [$change->customer, $change]), ['decision' => 'approved'])->assertForbidden();
    $this->get(route('portal.profile.edit'))->assertDontSee($change->reason);
    $this->actingAs(identityUser('admin'))->patch(route('customers.identity-changes.update', [$customer, $change]), ['decision' => 'approved'])->assertNotFound();
    expect($change->fresh()->status)->toBe('pending');
});

it('forbids self approval even for a staff account', function () {
    $admin = identityUser('admin');
    $change = IdentityChangeRequest::factory()->create(['requested_by' => $admin->id]);

    $this->actingAs($admin)->patch(route('customers.identity-changes.update', [$change->customer, $change]), ['decision' => 'approved'])->assertForbidden();
    expect($change->fresh()->status)->toBe('pending');
});

it('protects submission from guests and disabled profile editing and validates input', function () {
    $this->post(route('portal.identity-changes.store'))->assertRedirect(route('login'));
    $user = identityUser('customer');
    Customer::factory()->for($user)->create();
    $this->actingAs($user)->post(route('portal.identity-changes.store'), [])->assertSessionHasErrors(['first_name', 'last_name', 'reason']);
    Setting::query()->updateOrCreate(
        ['setting_group' => 'portal', 'setting_key' => 'allow_profile_edit'],
        ['value' => 'false', 'value_type' => 'boolean', 'is_public' => false],
    );
    $this->post(route('portal.identity-changes.store'), [])->assertForbidden();
    $this->assertDatabaseCount('identity_change_requests', 0);
});
