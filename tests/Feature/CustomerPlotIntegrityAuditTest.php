<?php

use App\Models\Customer;
use App\Models\Plot;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the audit reports inconsistent records without changing them', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user)->create();
    $plot = Plot::factory()->create(['commercial_status' => 'available']);
    $subscription = Subscription::factory()->for($plot)->for($customer)->create(['commercial_status' => 'active']);
    $customer->delete();

    $this->artisan('integrity:audit-customer-plots')
        ->expectsOutputToContain("Parcelle #{$plot->id} (available) incompatible avec la souscription #{$subscription->id}")
        ->expectsOutput("Client #{$customer->id} en corbeille avec une souscription bloquante.")
        ->expectsOutput("Client #{$customer->id} en corbeille lié au compte #{$user->id}.")
        ->assertSuccessful();

    expect($plot->refresh()->commercial_status)->toBe('available');
    $this->assertSoftDeleted($customer);
    $this->assertDatabaseCount('audit_logs', 0);

    $this->artisan('integrity:audit-customer-plots', ['--strict' => true])
        ->expectsOutput('Incohérences à vérifier : 2.')->assertFailed();
});

test('the strict audit reports a normal archived link without counting it as an inconsistency', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user)->create();
    $customer->delete();

    $this->artisan('integrity:audit-customer-plots', ['--strict' => true])
        ->expectsOutput("Client #{$customer->id} en corbeille lié au compte #{$user->id}.")
        ->expectsOutput('Incohérences à vérifier : 0.')
        ->assertSuccessful();
});

test('explicit repair changes only the eligible plot and records the repair', function () {
    $plot = Plot::factory()->create(['commercial_status' => 'available']);
    $other = Plot::factory()->create(['commercial_status' => 'available']);
    $subscription = Subscription::factory()->for($plot)->create(['commercial_status' => 'active']);
    Subscription::factory()->for($other)->create(['commercial_status' => 'pending']);

    $this->artisan('integrity:audit-customer-plots', ['--repair-plot' => $plot->id])->assertSuccessful();
    $this->artisan('integrity:audit-customer-plots', ['--repair-plot' => $plot->id])->assertFailed();

    expect($plot->refresh()->commercial_status)->toBe('subscribed')
        ->and($other->refresh()->commercial_status)->toBe('available')
        ->and($subscription->refresh()->commercial_status)->toBe('active');
    $this->assertDatabaseHas('audit_logs', ['action' => 'plot.integrity_repaired', 'entity_id' => $plot->id]);
    $this->assertDatabaseCount('audit_logs', 1);
});
