<?php

use App\Models\AncillaryFee;
use App\Models\AncillaryFeeType;
use App\Models\Contract;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('creates a unique contract dossier with a private PDF and audit record', function () {
    Storage::fake('local');
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
    $subscription = Subscription::factory()->create();

    $this->actingAs($admin)->post(route('subscriptions.contract.store', $subscription), ['signed_at' => '2026-09-15', 'status' => 'signed', 'document' => UploadedFile::fake()->create('contrat.pdf', 500, 'application/pdf')])->assertRedirect();

    $contract = Contract::query()->firstOrFail();
    expect($contract->contract_number)->toStartWith('CTR-')->and($contract->subscription_id)->toBe($subscription->id);
    Storage::disk('local')->assertExists($contract->document_path);
    $this->assertDatabaseHas('audit_logs', ['action' => 'contract.saved', 'entity_id' => $contract->id]);
    expect(AncillaryFee::query()->where('subscription_id', $subscription->id)->whereIn('fee_type', ['cadastral_number', 'occupancy_certificate', 'registration_certificate'])->count())->toBe(3);
});

it('requires a signature date before marking a contract signed', function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
    $subscription = Subscription::factory()->create();

    $this->actingAs($admin)->post(route('subscriptions.contract.store', $subscription), [
        'status' => 'signed',
    ])->assertSessionHasErrors('signed_at');

    $this->assertDatabaseCount('contracts', 0);
    $this->assertDatabaseCount('ancillary_fees', 0);
});

it('previews the same fees that signature records and preserves the signed schedule', function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
    $subscription = Subscription::factory()->create([
        'duration_months' => 36, 'expected_end_date' => '2029-01-31', 'development_payment_mode' => 'monthly',
    ]);
    $contractUrl = route('subscriptions.contract.store', $subscription);
    $signature = ['status' => 'signed', 'signed_at' => '2026-01-31'];

    $this->actingAs($admin)->get(route('subscriptions.show', ['subscription' => $subscription, 'preview_date' => '2026-01-31']))
        ->assertOk()->assertSee(__('Aperçu du contrat avant signature'))
        ->assertViewHas('contractPreview', fn (array $rows): bool => $rows[3]['count'] === 36
            && $rows[3]['first_due']->toDateString() === '2026-02-28'
            && $rows[3]['last_due']->toDateString() === '2029-01-31'
            && $rows[3]['total_cents'] === 108000);
    $this->assertDatabaseCount('contracts', 0);
    $this->assertDatabaseCount('ancillary_fees', 0);

    $this->post($contractUrl, $signature)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('ancillary_fees', ['subscription_id' => $subscription->id, 'fee_type' => 'development', 'installment_number' => 1, 'due_date' => '2026-02-28', 'amount_due' => '30.00']);

    $feeType = AncillaryFeeType::query()->where('code', 'development')->firstOrFail();
    $pricing = $feeType->pricing_options;
    $pricing['three_years']['monthly'] = '99.00';
    $feeType->update(['pricing_options' => $pricing]);

    $this->post($contractUrl, [...$signature, 'signed_at' => '2026-02-01'])->assertSessionHasErrors('signed_at');
    $this->post($contractUrl, $signature)->assertSessionHasNoErrors();
    expect($subscription->contract()->sole()->signed_at->toDateString())->toBe('2026-01-31');
    $this->assertDatabaseCount('ancillary_fees', 39);
    $this->assertDatabaseHas('ancillary_fees', ['subscription_id' => $subscription->id, 'fee_type' => 'development', 'installment_number' => 36, 'due_date' => '2029-01-31', 'amount_due' => '30.00']);
});

it('requires configured long term fees and uses them when signing the contract', function (int $duration, string $option) {
    Storage::fake('local');
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
    $subscription = Subscription::factory()->create([
        'duration_months' => $duration, 'expected_end_date' => '2046-01-31', 'development_payment_mode' => 'total',
    ]);
    $url = route('subscriptions.contract.store', $subscription);
    $signature = ['status' => 'signed', 'signed_at' => '2026-01-31'];

    $this->actingAs($admin)->post($url, [...$signature, 'document' => UploadedFile::fake()->create('contrat.pdf', 50, 'application/pdf')])
        ->assertSessionHasErrors('contract_fees');
    $this->assertDatabaseCount('contracts', 0);
    $this->assertDatabaseCount('ancillary_fees', 0);
    expect(Storage::disk('local')->allFiles())->toBe([]);

    $feeType = AncillaryFeeType::query()->where('code', 'development')->firstOrFail();
    $this->put(route('ancillary-fee-types.update', $feeType), [
        'name' => $feeType->name,
        'pricing_options' => [...$feeType->pricing_options, $option => ['total' => '900.00', 'monthly' => '25.00', 'cadastral_months_before_end' => 30]],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, $signature)->assertRedirect()->assertSessionHasNoErrors();

    $this->assertDatabaseHas('ancillary_fees', ['subscription_id' => $subscription->id, 'fee_type' => 'development', 'amount_due' => '900.00', 'due_date' => '2026-02-28']);
    $this->assertDatabaseHas('ancillary_fees', ['subscription_id' => $subscription->id, 'fee_type' => 'cadastral_number', 'due_date' => '2043-07-31']);
})->with([[180, 'fifteen_years'], [240, 'twenty_years']]);

it('rejects non PDF contract documents', function () {
    Storage::fake('local');
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());

    $this->actingAs($admin)->post(route('subscriptions.contract.store', Subscription::factory()->create()), ['status' => 'draft', 'document' => UploadedFile::fake()->create('contrat.exe', 10, 'application/octet-stream')])->assertSessionHasErrors('document');
});

it('downloads the contract only for its subscription and returns 404 for a missing file', function () {
    Storage::fake('local');
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $contract = Contract::factory()->create(['document_path' => 'contracts/test.pdf']);
    Storage::disk('local')->put($contract->document_path, '%PDF test');
    $url = route('subscriptions.contract.download', [$contract->subscription, $contract]);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs($admin)->get($url)->assertDownload($contract->contract_number.'.pdf');
    $this->get(route('subscriptions.contract.download', [Subscription::factory()->create(), $contract]))->assertNotFound();
    Storage::disk('local')->delete($contract->document_path);
    $this->get($url)->assertNotFound();
});
