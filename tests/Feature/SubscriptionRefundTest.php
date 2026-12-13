<?php

use App\Models\Payment;
use App\Models\Plot;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('a terminated subscription can be refunded in stages and its plot released only after full reimbursement', function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    Storage::fake('local');
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
    $commercial = User::factory()->create();
    $commercial->roles()->attach(Role::query()->where('name', 'commercial')->firstOrFail());
    $plot = Plot::factory()->create(['commercial_status' => 'subscribed']);
    $subscription = Subscription::factory()->for($plot)->create(['commercial_status' => 'active']);
    $payment = Payment::factory()->for($subscription)->create(['amount' => '175.00', 'status' => 'validated']);
    $receipt = Receipt::factory()->for($payment)->create();
    $refundUrl = route('subscriptions.refunds.store', $subscription);
    $releaseUrl = route('plots.release', $plot);
    $release = ['release_reason' => 'Dossier vérifié', 'release_confirmed' => '1'];
    $refund = [
        'refund_amount' => '100.00', 'refund_currency' => 'USD', 'refunded_on' => now()->toDateString(),
        'refund_method' => 'bank_transfer', 'refund_reference' => 'REM-100',
        'refund_proof' => UploadedFile::fake()->createWithContent('preuve.pdf', "%PDF-1.4\n"),
    ];

    $this->actingAs($commercial)->post($refundUrl, $refund)->assertForbidden();
    $this->actingAs($admin)->post($refundUrl, $refund)->assertSessionHasErrors('refund_amount');
    $this->patch(route('subscriptions.status', $subscription), ['commercial_status' => 'terminated'])->assertRedirect();
    $this->get(route('subscriptions.show', $subscription))->assertOk()->assertSee('refund_amount');
    $this->patch($releaseUrl, $release)->assertSessionHasErrors('release_reason');
    $this->post($refundUrl, [...$refund, 'refund_amount' => '175.01'])->assertSessionHasErrors('refund_amount');
    expect(Storage::disk('local')->allFiles('subscription-refunds'))->toBe([]);

    $this->post($refundUrl, $refund)->assertRedirect(route('subscriptions.show', $subscription));
    $record = $subscription->refunds()->sole();
    Storage::disk('local')->assertExists($record->proof_path);
    $proofUrl = route('subscriptions.refunds.proof', [$subscription, $record]);
    $this->get($proofUrl)->assertDownload();
    $this->actingAs($commercial)->get($proofUrl)->assertForbidden();

    $this->actingAs($admin)->post($refundUrl, $refund)->assertSessionHasErrors('refund_reference');
    $this->patch($releaseUrl, $release)->assertSessionHasErrors('release_reason');
    $this->patch(route('payments.reverse', $payment), ['reason' => 'Correction du paiement'])->assertSessionHasErrors('reason');
    $this->post($refundUrl, [...$refund, 'refund_amount' => '75.00', 'refund_reference' => 'REM-075'])->assertRedirect();
    $this->patch($releaseUrl, $release)->assertRedirect(route('plots.show', $plot));

    expect($plot->refresh()->commercial_status)->toBe('available')
        ->and($payment->refresh()->status)->toBe('validated');
    $this->assertModelExists($receipt);
    $this->assertDatabaseCount('subscription_refunds', 2);
    $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.refund_recorded', 'entity_id' => $subscription->id]);
});
