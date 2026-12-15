<?php

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Notifications\CustomerProblemReportedNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
});

it('delivers a customer report only to active administrators and displays it in notifications', function () {
    $customer = Customer::factory()->for(problemReportUser('customer'))->create();
    $admin = problemReportUser('admin');
    $superAdmin = problemReportUser('super_admin');
    $suspendedAdmin = problemReportUser('admin', 'suspended');
    $otherCustomer = problemReportUser('customer');
    $description = "Le reçu ne s’ouvre pas.\nVoici le texte affiché.";
    $form = route('portal.problem-reports.create');

    $this->actingAs($customer->user)->get($form)->assertOk()->assertSee(__('portal.problem_report.title'));
    $this->post(route('portal.problem-reports.store'), [
        'subject' => 'Reçu introuvable',
        'description' => $description,
        'customer_id' => 0,
    ])->assertRedirect($form)->assertSessionHas('status', __('portal.problem_report.sent'));

    $notice = $admin->unreadNotifications()->sole();
    expect($notice->type)->toBe(CustomerProblemReportedNotification::class)
        ->and($notice->data['details'])->toBe($description)
        ->and($notice->data['action_url'])->toBe(route('customers.show', $customer, false));
    expect($superAdmin->unreadNotifications()->count())->toBe(1);
    expect($suspendedAdmin->notifications()->exists())->toBeFalse();
    expect($otherCustomer->notifications()->exists())->toBeFalse();

    $this->actingAs($admin)->get(route('notifications.index'))->assertOk()
        ->assertSee($customer->customer_number)->assertSee('Reçu introuvable')->assertSee($description);
});

it('rejects reports with missing or oversized text without notifying anyone', function () {
    $customer = Customer::factory()->for(problemReportUser('customer'))->create();
    problemReportUser('admin');

    $this->actingAs($customer->user)->from(route('portal.problem-reports.create'))
        ->post(route('portal.problem-reports.store'), ['subject' => '', 'description' => str_repeat('a', 2001)])
        ->assertRedirect(route('portal.problem-reports.create'))->assertSessionHasErrors(['subject', 'description']);

    expect(DatabaseNotification::query()->count())->toBe(0);
});

it('keeps the report in the form when no active administrator can receive it', function () {
    $customer = Customer::factory()->for(problemReportUser('customer'))->create();
    $form = route('portal.problem-reports.create');

    $this->actingAs($customer->user)->from($form)
        ->post(route('portal.problem-reports.store'), ['subject' => 'Paiement', 'description' => 'Mon paiement est absent.'])
        ->assertRedirect($form)
        ->assertSessionHasErrors(['description' => __('portal.problem_report.unavailable')])
        ->assertSessionHasInput('description', 'Mon paiement est absent.');

    expect(DatabaseNotification::query()->count())->toBe(0);
});

it('restricts the problem reporting form and submission to portal customers', function () {
    $form = route('portal.problem-reports.create');
    $submit = route('portal.problem-reports.store');

    $this->get($form)->assertRedirect(route('login'));
    $this->post($submit)->assertRedirect(route('login'));

    $this->actingAs(problemReportUser('super_admin'));
    $this->get($form)->assertForbidden();
    $this->post($submit)->assertForbidden();
});

function problemReportUser(string $role, string $status = 'active'): User
{
    $user = User::factory()->create(['status' => $status]);
    $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

    return $user;
}
