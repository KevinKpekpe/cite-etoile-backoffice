<?php

use App\Models\AncillaryFee;
use App\Models\Customer;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $this->user = User::factory()->create(['first_name' => 'Amina', 'last_name' => 'Mbuyi']);
    $this->user->roles()->attach(Role::query()->where('name', 'customer')->firstOrFail());
    $this->customer = Customer::factory()->create(['user_id' => $this->user->id, 'first_name' => 'Amina', 'last_name' => 'Mbuyi']);
});

it('shows only the connected customer dashboard totals and next installment', function () {
    $subscription = Subscription::factory()->for($this->customer)->create(['contract_total' => '1000.00', 'amount_paid' => '400.00']);
    Payment::factory()->for($subscription)->create(['customer_id' => $this->customer->id, 'amount' => '400.00', 'status' => 'validated']);
    Installment::factory()->for($subscription)->create(['due_date' => now()->addDays(5), 'status' => 'upcoming']);
    $other = Subscription::factory()->create(['contract_total' => '9000.00']);
    Payment::factory()->for($other)->create(['customer_id' => $other->customer_id, 'amount' => '8000.00', 'status' => 'validated']);

    $this->actingAs($this->user)->get(route('portal.dashboard'))->assertOk()
        ->assertSee('400,00 USD')->assertSee('600,00 USD')->assertDontSee('8 000,00 USD');
});

it('keeps closed subscriptions in history without including their balances or installments in amounts due', function (string $status) {
    $open = Subscription::factory()->for($this->customer)->create(['contract_total' => '1000.00']);
    $closed = Subscription::factory()->for($this->customer)->create([
        'subscription_number' => 'SUB-CLOSED',
        'contract_total' => '8400.00',
        'commercial_status' => $status,
    ]);
    $next = Installment::factory()->for($open)->create(['due_date' => '2030-04-20', 'status' => 'upcoming']);
    $old = Installment::factory()->for($closed)->create(['due_date' => '2030-04-10', 'status' => 'overdue']);

    $this->actingAs($this->user)->get(route('portal.dashboard'))->assertOk()
        ->assertViewHas('remaining', 1000.0)
        ->assertViewHas('nextInstallment', fn (Installment $installment): bool => $installment->is($next))
        ->assertSee('SUB-CLOSED')->assertDontSee('8 400,00 USD');

    $this->get(route('portal.installments.index'))->assertOk()
        ->assertSee('20/04/2030')->assertDontSee('10/04/2030');
    $this->get(route('portal.subscriptions.show', $closed))->assertOk()
        ->assertSee(__('portal.historical_schedule'))->assertSee($old->due_date->format('d/m/Y'));
})->with(['cancelled', 'terminated', 'completed']);

it('keeps the original parcel and plan visible when they have been moved to the trash', function () {
    $subscription = Subscription::factory()->for($this->customer)->create(['commercial_status' => 'cancelled']);
    $plot = $subscription->plot;
    $plan = $subscription->paymentPlan;
    $plot->delete();
    $plan->delete();

    $this->actingAs($this->user)->get(route('portal.dashboard'))->assertOk()->assertSee($plot->reference)->assertSee($plan->name);
    $this->get(route('portal.subscriptions.index'))->assertOk()->assertSee($plot->reference)->assertSee($plan->name);
    $this->get(route('portal.subscriptions.show', $subscription))->assertOk()->assertSee($plot->reference)->assertSee($plan->name);
});

it('lists only owned subscriptions payments installments and receipts', function () {
    $owned = Subscription::factory()->for($this->customer)->create(['subscription_number' => 'SUB-OWNED']);
    $foreign = Subscription::factory()->create(['subscription_number' => 'SUB-FOREIGN']);
    Payment::factory()->for($owned)->create(['customer_id' => $this->customer->id, 'payment_reference' => 'PAY-OWNED']);
    Payment::factory()->for($foreign)->create(['customer_id' => $foreign->customer_id, 'payment_reference' => 'PAY-FOREIGN']);
    Installment::factory()->for($owned)->create(['status' => 'upcoming']);
    Receipt::factory()->for(Payment::query()->where('payment_reference', 'PAY-OWNED')->firstOrFail())->create(['customer_id' => $this->customer->id, 'subscription_id' => $owned->id, 'receipt_number' => 'REC-OWNED']);

    $this->actingAs($this->user)->get(route('portal.subscriptions.index'))->assertSee('SUB-OWNED')->assertDontSee('SUB-FOREIGN');
    $this->get(route('portal.payments.index'))->assertSee('PAY-OWNED')->assertDontSee('PAY-FOREIGN');
    $this->get(route('portal.installments.index'))->assertOk();
    $ownedFee = AncillaryFee::factory()->for($owned)->create(['fee_type' => 'survey']);
    $foreignFee = AncillaryFee::factory()->for($foreign)->create(['fee_type' => 'registration_certificate']);
    $this->get(route('portal.ancillary-fees.index'))->assertOk()->assertSee('Bornage')->assertDontSee('Certificat d’enregistrement');
    expect($ownedFee->subscription_id)->not->toBe($foreignFee->subscription_id);
    $this->get(route('portal.receipts.index'))->assertSee('REC-OWNED');
});

it('returns not found when a customer changes a subscription identifier', function () {
    $foreign = Subscription::factory()->create();

    $this->actingAs($this->user)->get(route('portal.subscriptions.show', $foreign))->assertNotFound();
});

it('requires a valid signed link and ownership to download receipts', function () {
    $ownedPayment = Payment::factory()->create(['customer_id' => $this->customer->id, 'subscription_id' => Subscription::factory()->for($this->customer)->create()->id]);
    $ownedReceipt = Receipt::factory()->for($ownedPayment)->create(['customer_id' => $this->customer->id, 'subscription_id' => $ownedPayment->subscription_id, 'pdf_path' => 'receipts/owned.pdf']);
    Storage::disk('local')->put('receipts/owned.pdf', '%PDF test');
    $foreignReceipt = Receipt::factory()->create(['pdf_path' => 'receipts/foreign.pdf']);
    Storage::disk('local')->put('receipts/foreign.pdf', '%PDF foreign');

    $this->actingAs($this->user)->get(route('portal.receipts.download', $ownedReceipt))->assertForbidden();
    $this->get(URL::temporarySignedRoute('portal.receipts.download', now()->addMinute(), $ownedReceipt))->assertDownload($ownedReceipt->receipt_number.'.pdf');
    $this->get(URL::temporarySignedRoute('portal.receipts.download', now()->addMinute(), $foreignReceipt))->assertNotFound();
});

it('lists only the connected customer’s ancillary fees and scopes their receipt downloads', function () {
    $owned = Subscription::factory()->for($this->customer)->create();
    $foreignCustomer = Customer::factory()->create();
    $foreign = Subscription::factory()->for($foreignCustomer)->create();
    $ownedFee = AncillaryFee::factory()->for($owned)->create([
        'fee_type' => 'cadastral_number', 'amount_due' => '30.00', 'amount_paid' => '30.00', 'status' => 'paid',
    ]);
    $foreignFee = AncillaryFee::factory()->for($foreign)->create(['fee_type' => 'registration_certificate']);
    $ownedPayment = Payment::factory()->create([
        'customer_id' => $this->customer->id, 'subscription_id' => $owned->id,
        'ancillary_fee_id' => $ownedFee->id, 'amount' => '30.00',
    ]);
    $ownedReceipt = Receipt::factory()->for($ownedPayment)->create([
        'customer_id' => $this->customer->id, 'subscription_id' => $owned->id,
        'receipt_number' => 'REC-FEE-OWNED', 'pdf_path' => 'receipts/fee-owned.pdf',
    ]);
    $foreignPayment = Payment::factory()->create([
        'customer_id' => $foreignCustomer->id, 'subscription_id' => $foreign->id,
        'ancillary_fee_id' => $foreignFee->id, 'amount' => '800.00',
    ]);
    $foreignReceipt = Receipt::factory()->for($foreignPayment)->create([
        'customer_id' => $foreignCustomer->id, 'subscription_id' => $foreign->id,
        'receipt_number' => 'REC-FEE-FOREIGN', 'pdf_path' => 'receipts/fee-foreign.pdf',
    ]);
    Storage::disk('local')->put('receipts/fee-owned.pdf', '%PDF owned fee');
    Storage::disk('local')->put('receipts/fee-foreign.pdf', '%PDF foreign fee');

    $this->actingAs($this->user)->get(route('portal.ancillary-fees.index'))
        ->assertOk()->assertSee('Numéro cadastral')->assertDontSee('Certificat d’enregistrement');
    $this->get(URL::temporarySignedRoute('portal.receipts.download', now()->addMinute(), $ownedReceipt))
        ->assertDownload('REC-FEE-OWNED.pdf');
    $this->get(URL::temporarySignedRoute('portal.receipts.download', now()->addMinute(), $foreignReceipt))
        ->assertNotFound();
});

it('updates allowed profile fields and audits the change', function () {
    $payload = ['first_name' => 'Amina', 'last_name' => 'Mbuyi', 'middle_name' => $this->customer->middle_name, 'phone' => '+243999000111', 'secondary_phone' => null, 'whatsapp' => null, 'email' => 'aminata@example.test', 'address' => 'Kinshasa', 'commune' => 'Gombe', 'city' => 'Kinshasa', 'country' => 'RDC'];

    $this->actingAs($this->user)->put(route('portal.profile.update'), [...$payload, 'username' => 'Amina_Mbuyi'])->assertRedirect()->assertSessionHasNoErrors();

    $this->assertDatabaseHas('customers', ['id' => $this->customer->id, 'first_name' => 'Amina', 'phone' => '+243999000111']);
    $this->assertDatabaseHas('users', ['id' => $this->user->id, 'email' => 'aminata@example.test', 'username' => 'amina_mbuyi']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'portal.profile.updated', 'entity_id' => $this->customer->id]);
});

it('lets a client change their password after verifying the current password', function () {
    $this->user->update(['password' => Hash::make('CurrentPassword123!')]);

    $this->actingAs($this->user)->put(route('portal.profile.password.update'), [
        'current_password' => 'CurrentPassword123!',
        'password' => 'UpdatedPassword456!',
        'password_confirmation' => 'UpdatedPassword456!',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(Hash::check('UpdatedPassword456!', $this->user->fresh()->password))->toBeTrue();
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'portal.profile.password_changed',
        'user_id' => $this->user->id,
        'entity_id' => $this->user->id,
    ]);
});

it('rejects a client password change when the current password or confirmation is invalid', function () {
    $this->user->update(['password' => Hash::make('CurrentPassword123!')]);

    $this->actingAs($this->user)->put(route('portal.profile.password.update'), [
        'current_password' => 'wrong-password',
        'password' => 'UpdatedPassword456!',
        'password_confirmation' => 'not-the-same',
    ])->assertSessionHasErrors(['current_password', 'password']);
});

it('rejects invalid profile data and users without portal permission', function () {
    $this->actingAs($this->user)->put(route('portal.profile.update'), ['first_name' => '', 'last_name' => '', 'phone' => ''])->assertSessionHasErrors(['first_name', 'last_name', 'phone']);

    $staff = User::factory()->create();
    $staff->roles()->attach(Role::query()->where('name', 'commercial')->firstOrFail());
    $this->actingAs($staff)->get(route('portal.dashboard'))->assertForbidden();
});

it('rejects identity changes without applying other profile changes', function (string $field) {
    $original = $this->customer->fresh()->getAttributes();
    $payload = ['first_name' => $this->customer->first_name, 'last_name' => $this->customer->last_name, 'phone' => '123456789'];
    $payload[$field] = 'Unauthorized change';

    $this->actingAs($this->user)->put(route('portal.profile.update'), $payload)
        ->assertSessionHasErrors([$field => __('portal.identity_change_requires_staff')]);

    expect($this->customer->fresh()->getAttributes())->toBe($original);
    expect($this->user->fresh()->first_name)->toBe('Amina');
    $this->assertDatabaseMissing('audit_logs', ['action' => 'portal.profile.updated']);
})->with(['first_name', 'last_name', 'middle_name', 'nationality']);

it('only lists validated payments for the connected customer', function () {
    $subscription = Subscription::factory()->for($this->customer)->create();
    Payment::factory()->for($subscription)->create(['customer_id' => $this->customer->id, 'status' => 'validated', 'payment_reference' => 'PAY-VALID']);
    Payment::factory()->for($subscription)->create(['customer_id' => $this->customer->id, 'status' => 'reversed', 'payment_reference' => 'PAY-REVERSED']);

    $this->actingAs($this->user)->get(route('portal.payments.index'))
        ->assertSee('PAY-VALID')->assertDontSee('PAY-REVERSED');
});

it('refuses previously signed downloads after a receipt or payment is cancelled', function (string $receiptStatus, string $paymentStatus) {
    $payment = Payment::factory()->create(['customer_id' => $this->customer->id]);
    $receipt = Receipt::factory()->for($payment)->create(['pdf_path' => 'receipts/cancelled.pdf', 'status' => 'valid']);
    Storage::disk('local')->put($receipt->pdf_path, '%PDF old valid receipt');
    $url = URL::temporarySignedRoute('portal.receipts.download', now()->addMinutes(10), $receipt);
    $receipt->update(['status' => $receiptStatus]);
    $payment->update(['status' => $paymentStatus]);

    $this->actingAs($this->user)->get($url)->assertNotFound();

    $this->get(route('portal.receipts.index'))->assertDontSee($url, false);
    $this->assertDatabaseMissing('audit_logs', ['action' => 'portal.receipt.downloaded']);
})->with([['cancelled', 'validated'], ['valid', 'reversed']]);
