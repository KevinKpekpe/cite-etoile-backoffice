<?php

use App\Models\Customer;
use App\Models\Installment;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\InstallmentReminderNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
});

function notificationUser(string $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

    return $user;
}

function notificationInstallment(User $customerUser, ?User $assignedAgent, Carbon $dueDate, array $attributes = []): Installment
{
    $customer = Customer::factory()->create([
        'user_id' => $customerUser->id,
        'assigned_to' => $assignedAgent?->id,
    ]);
    $subscription = Subscription::factory()->for($customer)->create();

    return Installment::factory()->for($subscription)->create(array_merge([
        'due_date' => $dueDate->toDateString(),
        'amount_due' => '300.00',
        'amount_paid' => '0.00',
        'status' => $dueDate->isPast() ? 'overdue' : 'upcoming',
    ], $attributes));
}

it('sends upcoming reminders to the customer assigned agent and financial supervisors', function () {
    $this->travelTo(Carbon::parse('2026-10-12 08:00:00', 'Africa/Kinshasa'));
    $customer = notificationUser('customer');
    $agent = notificationUser('commercial');
    $financeManager = notificationUser('finance_manager');
    $admin = notificationUser('admin');
    $superAdmin = notificationUser('super_admin');
    $unrelatedCommercial = notificationUser('commercial');
    $installment = notificationInstallment($customer, $agent, now()->addDays(3));

    $this->artisan('notifications:send-installment-reminders')->assertSuccessful();

    expect($customer->notifications()->count())->toBe(1)
        ->and($agent->notifications()->count())->toBe(1)
        ->and($financeManager->notifications()->count())->toBe(1)
        ->and($admin->notifications()->count())->toBe(1)
        ->and($superAdmin->notifications()->count())->toBe(1)
        ->and($unrelatedCommercial->notifications()->count())->toBe(0)
        ->and($customer->notifications()->firstOrFail()->data['installment_id'])->toBe($installment->id)
        ->and($customer->notifications()->firstOrFail()->data['type'])->toBe('upcoming');
});

it('sends overdue reminders every two days starting the day after the deadline without duplicates', function () {
    $customer = notificationUser('customer');
    $installment = notificationInstallment($customer, null, Carbon::parse('2026-10-01'));

    foreach (['2026-10-02 08:00:00', '2026-10-04 08:00:00', '2026-10-06 08:00:00'] as $date) {
        $this->travelTo(Carbon::parse($date, 'Africa/Kinshasa'));
        $this->artisan('notifications:send-installment-reminders')->assertSuccessful();
        $this->artisan('notifications:send-installment-reminders')->assertSuccessful();
    }

    expect($customer->notifications()->count())->toBe(3)
        ->and($customer->notifications()->get()->pluck('data')->pluck('type')->unique()->all())->toBe(['overdue'])
        ->and($customer->notifications()->get()->pluck('data')->pluck('installment_id')->unique()->all())->toBe([$installment->id]);
});

it('does not send overdue reminders on intervening days', function () {
    $this->travelTo(Carbon::parse('2026-10-13 08:00:00', 'Africa/Kinshasa'));
    $customer = notificationUser('customer');
    notificationInstallment($customer, null, now()->subDays(2));

    $this->artisan('notifications:send-installment-reminders')->assertSuccessful();

    expect($customer->notifications()->count())->toBe(0);
});

it('excludes fully paid installments from reminders', function () {
    $this->travelTo(Carbon::parse('2026-10-12 08:00:00', 'Africa/Kinshasa'));
    $customer = notificationUser('customer');
    notificationInstallment($customer, null, now()->addDays(3), ['amount_paid' => '300.00', 'status' => 'paid']);

    $this->artisan('notifications:send-installment-reminders')->assertSuccessful();

    expect($customer->notifications()->count())->toBe(0);
});

it('shows the notification center to customers and staff', function () {
    $customer = notificationUser('customer');
    $staff = notificationUser('commercial');
    $installment = notificationInstallment($customer, $staff, now()->addDay());
    $customer->notify(new InstallmentReminderNotification($installment, 'upcoming', 'customer-center'));
    $staff->notify(new InstallmentReminderNotification($installment, 'upcoming', 'staff-center'));

    $this->actingAs($customer)->get(route('notifications.index'))->assertOk()
        ->assertSee('Notifications')->assertSee('Échéance à venir');
    $this->actingAs($staff)->get(route('notifications.index'))->assertOk()
        ->assertSee('Notifications')->assertSee('Échéance à venir');
});

it('shows the notification navigation entry to customers and staff', function () {
    $customer = notificationUser('customer');
    Customer::factory()->create(['user_id' => $customer->id]);
    $staff = notificationUser('commercial');

    $this->actingAs($customer)->get(route('portal.dashboard'))->assertOk()
        ->assertSee(route('notifications.index'), false)
        ->assertSee('data-notification-icon', false)
        ->assertSeeInOrder(['Notifications', 'Vue d’ensemble']);
    $this->actingAs($staff)->get(route('dashboard'))->assertOk()
        ->assertSee(route('notifications.index'), false)
        ->assertSee('data-notification-icon', false)
        ->assertSeeInOrder(['Notifications', 'Tableau de bord']);
});

it('switches the notification center between french and english', function () {
    $customer = notificationUser('customer');
    $installment = notificationInstallment($customer, null, now()->addDay());
    $customer->notify(new InstallmentReminderNotification($installment, 'upcoming', 'translated-center'));

    $this->actingAs($customer)->post(route('locale.update'), ['locale' => 'en'])->assertRedirect();
    $this->get(route('notifications.index'))->assertOk()
        ->assertSee('Upcoming payment deadline')
        ->assertSee('Payment deadline reminders and important information.');

    $this->post(route('locale.update'), ['locale' => 'fr'])->assertRedirect();
    $this->get(route('notifications.index'))->assertOk()
        ->assertSee('Échéance à venir')
        ->assertSee('Rappels d’échéances et informations importantes.');
});

it('allows reading owned notifications and protects notifications belonging to another user', function () {
    $owner = notificationUser('commercial');
    $otherUser = notificationUser('commercial');
    $customer = notificationUser('customer');
    $installment = notificationInstallment($customer, $owner, now()->addDay());
    $owner->notify(new InstallmentReminderNotification($installment, 'upcoming', 'owned'));
    $notification = $owner->notifications()->firstOrFail();

    $this->actingAs($otherUser)->patch(route('notifications.read', $notification))->assertNotFound();
    expect($notification->fresh()->read_at)->toBeNull();

    $this->actingAs($owner)->patch(route('notifications.read', $notification))->assertRedirect();
    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('respects customer reminder preferences without suppressing staff reminders', function () {
    $this->travelTo(Carbon::parse('2026-10-12 08:00:00', 'Africa/Kinshasa'));
    $customer = notificationUser('customer', ['portal_notifications' => ['payment_reminders' => false]]);
    $agent = notificationUser('commercial');
    notificationInstallment($customer, $agent, now()->addDays(3));

    $this->artisan('notifications:send-installment-reminders')->assertSuccessful();

    expect($customer->notifications()->count())->toBe(0);
    expect($agent->notifications()->count())->toBe(1);

    $customer->update(['portal_notifications' => ['payment_reminders' => true]]);
    $this->artisan('notifications:send-installment-reminders')->assertSuccessful();
    expect($customer->notifications()->count())->toBe(1);
    expect($agent->notifications()->count())->toBe(1);
});

it('does not send advance reminders outside three days before the deadline', function (int $daysUntilDue) {
    $this->travelTo(Carbon::parse('2026-10-12 08:00:00', 'Africa/Kinshasa'));
    $customer = notificationUser('customer');
    notificationInstallment($customer, null, now()->addDays($daysUntilDue));

    $this->artisan('notifications:send-installment-reminders')->assertSuccessful();

    expect($customer->notifications()->count())->toBe(0);
})->with([0, 1, 2, 4, 7]);

it('stops overdue reminders once the remaining balance is paid', function () {
    $this->travelTo(Carbon::parse('2026-10-02 08:00:00', 'Africa/Kinshasa'));
    $customer = notificationUser('customer');
    $installment = notificationInstallment($customer, null, now()->subDay(), ['amount_paid' => '100.00']);
    $this->artisan('notifications:send-installment-reminders')->assertSuccessful();
    expect($customer->notifications()->count())->toBe(1);

    $installment->update(['amount_paid' => '300.00', 'status' => 'paid']);
    $this->travelTo(Carbon::parse('2026-10-04 08:00:00', 'Africa/Kinshasa'));
    $this->artisan('notifications:send-installment-reminders')->assertSuccessful();

    expect($customer->notifications()->count())->toBe(1);
});
