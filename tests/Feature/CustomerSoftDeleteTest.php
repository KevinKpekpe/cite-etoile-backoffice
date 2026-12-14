<?php

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Plot;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $this->admin = User::factory()->create();
    $this->admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());

    $this->superAdmin = User::factory()->create();
    $this->superAdmin->roles()->attach(Role::query()->where('name', 'super_admin')->firstOrFail());
});

test('authorized user can soft delete customer', function () {
    $customer = Customer::factory()->create();

    $response = $this->actingAs($this->admin)->delete(route('customers.destroy', $customer));

    $response->assertRedirect(route('customers.index'));
    expect(Customer::find($customer->id))->toBeNull()
        ->and(Customer::withTrashed()->find($customer->id))->not->toBeNull();
});

test('trashed customers page can be rendered', function () {
    $customer = Customer::factory()->create();
    $customer->delete();

    $response = $this->actingAs($this->admin)->get(route('customers.trashed'));

    $response->assertStatus(200);
    $response->assertSee($customer->first_name);
});

test('a blocking subscription prevents moving a customer to the trash', function (string $status) {
    $subscription = Subscription::factory()->create(['commercial_status' => $status]);
    $customer = $subscription->customer;

    $this->actingAs($this->admin)->delete(route('customers.destroy', $customer))
        ->assertRedirect()->assertSessionHas('error');

    expect($customer->fresh()->trashed())->toBeFalse()
        ->and($subscription->fresh()->commercial_status)->toBe($status);
})->with(['pending', 'active', 'suspended']);

test('permanent deletion preserves the customer and their financial history', function () {
    $subscription = Subscription::factory()->create(['commercial_status' => 'terminated']);
    $payment = Payment::factory()->for($subscription)->create();
    $receipt = Receipt::factory()->for($payment)->create();
    $customer = $subscription->customer;
    $customer->delete();

    $this->actingAs($this->superAdmin)->delete(route('customers.force-delete', $customer))
        ->assertRedirect()->assertSessionHas('error');

    $this->assertSoftDeleted($customer);
    $this->assertModelExists($subscription);
    $this->assertModelExists($payment);
    $this->assertModelExists($receipt);
});

test('a customer account cannot access the portal while its record is in the trash', function () {
    $user = User::factory()->create(['password' => 'Secret123!']);
    $user->roles()->attach(Role::query()->where('name', 'customer')->firstOrFail());
    $customer = Customer::factory()->for($user)->create();
    $customer->delete();

    $this->post(route('login.store'), ['identifier' => $user->email, 'password' => 'Secret123!'])
        ->assertSessionHasErrors('identifier');
    $this->assertGuest();
    $this->actingAs($user)->get(route('portal.dashboard'))->assertForbidden();

    $this->actingAs($this->admin)->post(route('customers.restore', $customer))->assertRedirect();
    $this->actingAs($user)->get(route('portal.dashboard'))->assertOk();
});

test('authorized user can restore soft deleted customer', function () {
    $customer = Customer::factory()->create();
    $customer->delete();

    $response = $this->actingAs($this->admin)->post(route('customers.restore', $customer));

    $response->assertRedirect(route('customers.show', $customer));
    expect(Customer::find($customer->id))->not->toBeNull();
});

test('super admin can force delete customer', function () {
    $customer = Customer::factory()->create();
    $customer->delete();

    $response = $this->actingAs($this->superAdmin)->delete(route('customers.force-delete', $customer));

    $response->assertRedirect(route('customers.trashed'));
    expect(Customer::withTrashed()->find($customer->id))->toBeNull();
});

test('moving a client to the trash revokes sessions and the remember token', function () {
    $user = User::factory()->create(['remember_token' => 'old-token']);
    $user->roles()->attach(Role::query()->where('name', 'customer')->firstOrFail());
    $customer = Customer::factory()->for($user)->create();
    DB::table('sessions')->insert(['id' => 'old-client-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($this->admin)->delete(route('customers.destroy', $customer))->assertRedirect(route('customers.index'));

    $this->assertDatabaseMissing('sessions', ['id' => 'old-client-session']);
    expect($user->refresh()->remember_token)->not->toBe('old-token');
});

test('reactivating an archived dossier leaves a suspended portal account suspended', function () {
    $user = User::factory()->create(['status' => 'suspended']);
    $customer = Customer::factory()->for($user)->create(['status' => 'archived']);

    $this->actingAs($this->admin)->patch(route('customers.reactivate', $customer))
        ->assertRedirect(route('customers.show', $customer));

    expect($customer->refresh()->status)->toBe('active')->and($user->refresh()->status)->toBe('suspended');
    $this->assertDatabaseHas('audit_logs', ['action' => 'customer.reactivated', 'entity_id' => $customer->id]);
});

test('an authorized agent can cancel a mistaken creation and free the plot in one operation', function () {
    $plot = Plot::factory()->create(['commercial_status' => 'reserved']);
    $subscription = Subscription::factory()->for($plot)->create(['commercial_status' => 'pending']);
    $customer = $subscription->customer;
    $url = route('customers.cancel-creation', $customer);

    $this->actingAs($this->admin)->post($url)->assertSessionHasErrors('cancellation_reason');
    $this->post($url, ['cancellation_reason' => 'Dossier créé en double'])
        ->assertRedirect(route('customers.trashed'));

    $this->assertSoftDeleted($customer);
    expect($subscription->refresh()->commercial_status)->toBe('cancelled')
        ->and($plot->refresh()->commercial_status)->toBe('available');
    $this->assertDatabaseHas('audit_logs', ['action' => 'customer.creation_cancelled', 'entity_id' => $customer->id, 'user_id' => $this->admin->id]);
});

test('a payment on the reservation prevents cancelling a mistaken creation', function () {
    $plot = Plot::factory()->create(['commercial_status' => 'reserved']);
    $subscription = Subscription::factory()->for($plot)->create(['commercial_status' => 'pending']);
    $payment = Payment::factory()->for($subscription)->create();
    $customer = $subscription->customer;
    $url = route('customers.cancel-creation', $customer);

    $this->actingAs(User::factory()->create())->post($url, ['cancellation_reason' => 'Doublon'])->assertForbidden();
    $this->actingAs($this->admin)->post($url, ['cancellation_reason' => 'Doublon'])->assertSessionHasErrors('cancellation_reason');

    $this->assertNotSoftDeleted($customer);
    $this->assertModelExists($payment);
    expect($subscription->refresh()->commercial_status)->toBe('pending')
        ->and($plot->refresh()->commercial_status)->toBe('reserved');
});
