<?php

use App\Models\AncillaryFee;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\Plot;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $this->commercial = User::factory()->create();
    $this->commercial->roles()->attach(Role::query()->where('name', 'commercial')->firstOrFail());
});

it('creates a subscription transactionally with a financial snapshot', function () {
    $customer = Customer::factory()->create();
    $plot = Plot::factory()->create(['commercial_status' => 'available']);
    $plan = PaymentPlan::factory()->create(['total_price' => '6200.00', 'monthly_amount' => '175.00', 'duration_months' => 36, 'active' => true]);

    $this->actingAs($this->commercial)->post(route('subscriptions.store'), [
        'customer_id' => $customer->id, 'plot_id' => $plot->id, 'payment_plan_id' => $plan->id,
        'subscription_date' => '2026-09-15', 'start_date' => '2026-10-01', 'development_payment_mode' => 'monthly',
    ])->assertRedirect();

    $subscription = Subscription::query()->firstOrFail();
    // Subscription always starts as pending; plot moves to reserved.
    expect($subscription->contract_total)->toBe('6200.00')
        ->and($subscription->monthly_amount)->toBe('175.00')
        ->and($subscription->duration_months)->toBe(36)
        ->and($subscription->development_payment_mode)->toBe('monthly')
        ->and($subscription->commercial_status)->toBe('pending')
        ->and($plot->refresh()->commercial_status)->toBe('reserved');
    $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.created', 'entity_id' => $subscription->id]);
});

it('changes a pending reservation and adjusts its negotiated price with an audited schedule', function () {
    $oldPlot = Plot::factory()->create(['commercial_status' => 'reserved']);
    $newPlot = Plot::factory()->create(['commercial_status' => 'available']);
    $plan = PaymentPlan::factory()->create(['duration_months' => 12, 'total_price' => '3600.00', 'monthly_amount' => '300.00', 'active' => true]);
    $subscription = Subscription::factory()->for($oldPlot)->create(['commercial_status' => 'pending']);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
    $payload = [
        'plot_id' => $newPlot->id, 'payment_plan_id' => $plan->id, 'start_date' => '2027-01-15',
        'development_payment_mode' => 'total', 'new_price' => '3000.05', 'reason' => 'Correction et remise approuvée',
    ];
    $url = route('subscriptions.reservation.update', $subscription);
    $this->actingAs($this->commercial)->patch($url, $payload)->assertSessionHasErrors('new_price');
    $this->actingAs($admin)->get(route('subscriptions.reservation.edit', $subscription))->assertOk()->assertSee('new_price');
    $this->patch($url, $payload)->assertRedirect(route('subscriptions.show', $subscription))->assertSessionHasNoErrors();

    expect($subscription->refresh()->contract_total)->toBe('3000.05')
        ->and($subscription->monthly_amount)->toBe('250.00')
        ->and($subscription->development_payment_mode)->toBe('total')
        ->and($oldPlot->refresh()->commercial_status)->toBe('available')
        ->and($newPlot->refresh()->commercial_status)->toBe('reserved');
    $this->assertDatabaseHas('installments', ['subscription_id' => $subscription->id, 'installment_number' => 12, 'amount_due' => '250.05']);
    $this->assertDatabaseCount('installments', 12);
    $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.reservation_updated', 'entity_id' => $subscription->id, 'user_id' => $admin->id]);
});

it('keeps the original reservation when the proposed plot is already occupied', function () {
    $oldPlot = Plot::factory()->create(['commercial_status' => 'reserved']);
    $occupiedPlot = Plot::factory()->create(['commercial_status' => 'available']);
    $subscription = Subscription::factory()->for($oldPlot)->create(['commercial_status' => 'pending']);
    Subscription::factory()->for($occupiedPlot)->create(['commercial_status' => 'active']);

    $this->actingAs($this->commercial)->patch(route('subscriptions.reservation.update', $subscription), [
        'plot_id' => $occupiedPlot->id, 'payment_plan_id' => $subscription->payment_plan_id,
        'start_date' => '2027-01-15', 'development_payment_mode' => 'monthly', 'reason' => 'Changer de parcelle',
    ])->assertSessionHasErrors('plot_id');

    expect($subscription->refresh()->plot_id)->toBe($oldPlot->id)
        ->and($oldPlot->refresh()->commercial_status)->toBe('reserved');
});

it('refuses editing a reservation with a signed contract or a payment', function (string $history) {
    $subscription = Subscription::factory()->create(['commercial_status' => 'pending']);
    if ($history === 'contract') {
        Contract::factory()->for($subscription)->create(['status' => 'signed', 'signed_at' => today()]);
    } else {
        Payment::factory()->for($subscription)->create();
    }

    $this->actingAs($this->commercial)->patch(route('subscriptions.reservation.update', $subscription), [
        'plot_id' => $subscription->plot_id, 'payment_plan_id' => $subscription->payment_plan_id,
        'start_date' => '2027-01-15', 'development_payment_mode' => 'total', 'reason' => 'Changer les conditions',
    ])->assertSessionHasErrors('reason');

    $this->assertDatabaseMissing('audit_logs', ['action' => 'subscription.reservation_updated', 'entity_id' => $subscription->id]);
})->with(['contract', 'payment']);

it('rejects unavailable plots and rolls back the subscription', function () {
    $plot = Plot::factory()->create(['commercial_status' => 'blocked']);

    $this->actingAs($this->commercial)->post(route('subscriptions.store'), ['customer_id' => Customer::factory()->create()->id, 'plot_id' => $plot->id, 'payment_plan_id' => PaymentPlan::factory()->create()->id, 'subscription_date' => '2026-09-15', 'start_date' => '2026-09-15', 'development_payment_mode' => 'monthly', 'commercial_status' => 'active'])->assertSessionHasErrors(['plot_id']);

    $this->assertDatabaseCount('subscriptions', 0);
});

it('distinguishes paid plot, unestablished fees and a financially settled subscription', function () {
    $subscription = Subscription::factory()->create([
        'commercial_status' => 'active', 'financial_status' => 'paid',
        'contract_total' => '3600.00', 'amount_paid' => '3600.00',
        'development_payment_mode' => 'total', 'includes_construction' => true,
    ]);
    $showUrl = route('subscriptions.show', $subscription);
    $request = $this->actingAs($this->commercial);

    $request->get($showUrl)->assertOk()->assertSee(__('Prix de la parcelle réglé'))
        ->assertSee(__('À établir'))->assertSee(__('Aucun avancement publié'))
        ->assertDontSee(__('Financièrement soldée'));

    foreach (['cadastral_number', 'occupancy_certificate', 'registration_certificate', 'development', 'survey'] as $type) {
        AncillaryFee::factory()->for($subscription)->create([
            'fee_type' => $type, 'amount_due' => '50.00',
            'amount_paid' => $type === 'survey' ? '0.00' : '50.00',
        ]);
    }
    $request->get($showUrl)->assertOk()->assertSee(__('Reste à payer'))
        ->assertDontSee(__('Financièrement soldée'))
        ->assertViewHas('settlement', fn (array $summary): bool => $summary['ancillary_balance'] === 50.0);

    $subscription->ancillaryFees()->where('fee_type', 'survey')->update(['amount_paid' => '50.00', 'status' => 'paid']);
    $request->get($showUrl)->assertOk()->assertSee(__('Financièrement soldée'))->assertSee(__('Signature à vérifier'));
    expect($subscription->refresh()->commercial_status)->toBe('active');
});

it('preserves snapshots after the selected plan changes', function () {
    $subscription = Subscription::factory()->create(['contract_total' => '3600.00', 'monthly_amount' => '300.00']);

    $subscription->paymentPlan()->update(['total_price' => '5000.00', 'monthly_amount' => '400.00']);

    expect($subscription->refresh()->contract_total)->toBe('3600.00')->and($subscription->monthly_amount)->toBe('300.00');
});

it('enforces status transitions and audits successful changes', function () {
    $subscription = Subscription::factory()->create(['commercial_status' => 'active']);

    $this->actingAs($this->commercial)->patch(route('subscriptions.status', $subscription), ['commercial_status' => 'draft'])->assertSessionHasErrors('commercial_status');
    $this->actingAs($this->commercial)->patch(route('subscriptions.status', $subscription), ['commercial_status' => 'suspended'])->assertRedirect();

    expect($subscription->refresh()->commercial_status)->toBe('suspended');
    $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.status_changed', 'entity_id' => $subscription->id]);
});

it('releases an unpaid reservation without contract history only for authorized cancellation', function () {
    $plot = Plot::factory()->create(['commercial_status' => 'reserved']);
    $subscription = Subscription::factory()->for($plot)->create(['commercial_status' => 'pending']);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());

    $this->actingAs($this->commercial)->patch(route('subscriptions.status', $subscription), ['commercial_status' => 'cancelled'])->assertForbidden();
    expect($plot->refresh()->commercial_status)->toBe('reserved');

    $this->actingAs($admin)->patch(route('subscriptions.status', $subscription), ['commercial_status' => 'cancelled'])->assertRedirect();
    expect($subscription->refresh()->commercial_status)->toBe('cancelled')
        ->and($plot->refresh()->commercial_status)->toBe('available');
});

it('retains the plot, payment and receipt when a paid subscription is terminated', function () {
    $plot = Plot::factory()->create(['commercial_status' => 'subscribed']);
    $subscription = Subscription::factory()->for($plot)->create(['commercial_status' => 'active']);
    $payment = Payment::factory()->for($subscription)->create();
    $receipt = Receipt::factory()->for($payment)->create();
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());

    $this->actingAs($admin)->patch(route('subscriptions.status', $subscription), ['commercial_status' => 'terminated'])
        ->assertRedirect()->assertSessionHas('warning');

    expect($subscription->refresh()->commercial_status)->toBe('terminated')
        ->and($plot->refresh()->commercial_status)->toBe('subscribed');
    $this->assertModelExists($payment);
    $this->assertModelExists($receipt);

    $this->put(route('plots.update', $plot), [
        'plot_number' => $plot->plot_number, 'avenue_id' => $plot->avenue_id,
        'commercial_status' => 'available', 'financial_status' => 'unpaid',
        'administrative_status' => 'not_started',
    ])->assertSessionHasErrors('commercial_status');

    $releaseUrl = route('plots.release', $plot);
    $this->patch($releaseUrl, ['release_reason' => 'Dossier vérifié'])->assertSessionHasErrors('release_confirmed');
    $this->actingAs($this->commercial)->patch($releaseUrl, ['release_reason' => 'Dossier vérifié', 'release_confirmed' => '1'])->assertForbidden();

    $this->actingAs($admin)->patch($releaseUrl, ['release_reason' => 'Dossier vérifié', 'release_confirmed' => '1'])
        ->assertSessionHasErrors('release_reason');

    expect($plot->refresh()->commercial_status)->toBe('subscribed');
    $this->assertDatabaseMissing('audit_logs', ['action' => 'plot.released', 'entity_id' => $plot->id]);
    $this->assertModelExists($payment);
    $this->assertModelExists($receipt);
});

it('cannot activate a draft or release its plot while another subscription occupies it', function () {
    $plot = Plot::factory()->create(['commercial_status' => 'subscribed']);
    $occupant = Subscription::factory()->for($plot)->create(['commercial_status' => 'active']);
    $draft = Subscription::factory()->for($plot)->create(['commercial_status' => 'draft']);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());

    $this->actingAs($admin)->patch(route('subscriptions.status', $draft), ['commercial_status' => 'pending'])
        ->assertSessionHasErrors('commercial_status');
    $this->patch(route('subscriptions.status', $draft), ['commercial_status' => 'cancelled'])->assertRedirect();

    expect($draft->refresh()->commercial_status)->toBe('cancelled')
        ->and($occupant->refresh()->commercial_status)->toBe('active')
        ->and($plot->refresh()->commercial_status)->toBe('subscribed');
});

it('does not expose backoffice subscriptions to customer accounts', function () {
    $customerUser = User::factory()->create();
    $customerUser->roles()->attach(Role::query()->where('name', 'customer')->firstOrFail());

    $this->actingAs($customerUser)->get(route('subscriptions.index'))->assertForbidden();
});

it('copies construction inclusion from the plan in both subscription creation paths', function (bool $included, string $path) {
    Mail::fake();
    $plan = PaymentPlan::factory()->create(['includes_construction' => $included, 'duration_months' => 0, 'frequency' => 'once', 'active' => true]);
    $plot = Plot::factory()->create(['commercial_status' => 'available']);
    $payload = ['plot_id' => $plot->id, 'payment_plan_id' => $plan->id, 'subscription_date' => now()->toDateString(), 'start_date' => now()->toDateString(), 'includes_construction' => ! $included];
    if ($path === 'subscriptions.store') {
        $payload += ['customer_id' => Customer::factory()->create()->id, 'development_payment_mode' => 'monthly'];
    } else {
        $payload += ['first_name' => 'Client', 'last_name' => 'Construction', 'phone' => '123456789', 'status' => 'active'];
    }

    $this->actingAs($this->commercial)->post(route($path), $payload)->assertRedirect()->assertSessionHasNoErrors();

    $subscription = Subscription::where('plot_id', $plot->id)->sole();
    expect($subscription->includes_construction)->toBe($included);
    $plan->update(['includes_construction' => ! $included]);
    expect($subscription->fresh()->includes_construction)->toBe($included);
})->with([true, false])->with(['subscriptions.store', 'customers.store']);
