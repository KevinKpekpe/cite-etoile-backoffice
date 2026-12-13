<?php

use App\Models\ConstructionUpdate;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\ConstructionPublishedNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    Storage::fake('local');
});

function constructionUser(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('keeps drafts and photos private until a single publication notifies the owner', function () {
    Notification::fake();
    $client = constructionUser('customer');
    $subscription = Subscription::factory()->for(Customer::factory()->for($client))->create(['includes_construction' => true]);
    $staff = constructionUser('admin');
    $data = ['title' => 'Fondations', 'description' => '<script>alert(1)</script>', 'work_date' => now()->toDateString(), 'progress' => 25, 'status' => 'in_progress', 'photos' => [UploadedFile::fake()->image('chantier.jpg')]];
    $this->actingAs($staff)->post(route('construction.store', $subscription), $data)->assertRedirect()->assertSessionHasNoErrors();
    $entry = $subscription->constructionUpdates()->sole();
    Storage::disk('local')->assertExists($entry->photos[0]);
    Notification::assertNothingSent();
    $this->actingAs($client)->get(route('portal.construction.index', $subscription))->assertOk()->assertDontSee('Fondations');
    $this->get(route('portal.construction.photo', [$subscription, $entry, 0]))->assertNotFound();

    $this->actingAs($staff)->post(route('construction.publish', [$subscription, $entry]))->assertRedirect();
    $this->post(route('construction.publish', [$subscription, $entry]))->assertRedirect();
    Notification::assertSentToTimes($client, ConstructionPublishedNotification::class, 1);
    $this->assertDatabaseHas('audit_logs', ['action' => 'construction.published', 'entity_id' => $entry->id]);
    $this->actingAs($client)->get(route('portal.construction.index', $subscription))->assertOk()->assertSee('Fondations')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    $this->get(route('portal.construction.photo', [$subscription, $entry, 0]))->assertOk();
    $otherClient = constructionUser('customer');
    Customer::factory()->for($otherClient)->create();
    $this->actingAs($otherClient)->get(route('portal.construction.index', $subscription))->assertNotFound();
    $this->get(route('portal.construction.photo', [$subscription, $entry, 0]))->assertNotFound();
});

it('requires justification for lower progress and allows editing only drafts', function () {
    Notification::fake();
    $previous = ConstructionUpdate::factory()->create(['published_at' => now(), 'progress' => 60]);
    $draft = ConstructionUpdate::factory()->for($previous->subscription)->create(['progress' => 30]);
    $staff = constructionUser('admin');
    $this->actingAs($staff)->post(route('construction.publish', [$draft->subscription, $draft]))->assertSessionHasErrors('publication');
    expect($draft->fresh()->published_at)->toBeNull();
    $data = [...$draft->only(['title', 'description', 'progress', 'status']), 'work_date' => now()->toDateString(), 'regression_reason' => 'Reprise des fondations'];
    $this->put(route('construction.update', [$draft->subscription, $draft]), $data)->assertRedirect()->assertSessionHasNoErrors();
    $this->get(route('construction.index', [$draft->subscription, 'edit' => $draft->id]))->assertSee('Reprise des fondations');
    $this->post(route('construction.publish', [$draft->subscription, $draft]))->assertRedirect()->assertSessionHasNoErrors();
    $this->put(route('construction.update', [$draft->subscription, $draft]), $data)->assertConflict();
});

it('refuses writes from customers and access without construction or to a mismatched update', function () {
    $draft = ConstructionUpdate::factory()->create();
    $this->get(route('portal.construction.index', $draft->subscription))->assertRedirect(route('login'));
    $this->actingAs(constructionUser('customer'))->post(route('construction.publish', [$draft->subscription, $draft]))->assertForbidden();
    $other = Subscription::factory()->create(['includes_construction' => true]);
    $this->actingAs(constructionUser('admin'))->post(route('construction.publish', [$other, $draft]))->assertNotFound();
    $other->update(['includes_construction' => false]);
    $this->get(route('construction.index', $other))->assertNotFound();
});

it('rejects invalid progress and non-image uploads', function () {
    $subscription = Subscription::factory()->create(['includes_construction' => true]);
    $this->actingAs(constructionUser('admin'))->post(route('construction.store', $subscription), [
        'title' => 'Invalid', 'description' => 'Invalid', 'work_date' => now()->toDateString(), 'progress' => 101, 'status' => 'in_progress', 'photos' => [UploadedFile::fake()->create('document.pdf')],
    ])->assertSessionHasErrors(['progress', 'photos.0']);
    $this->assertDatabaseCount('construction_updates', 0);
});

it('respects construction notification preferences and links to the correct project', function () {
    Notification::fake();
    $client = constructionUser('customer');
    $client->update(['portal_notifications' => ['construction_updates' => false]]);
    $subscription = Subscription::factory()->for(Customer::factory()->for($client))->create(['includes_construction' => true]);
    $entry = ConstructionUpdate::factory()->for($subscription)->create();
    $this->actingAs(constructionUser('admin'))->post(route('construction.publish', [$subscription, $entry]))->assertRedirect();
    Notification::assertNothingSent();
    expect((new ConstructionPublishedNotification($entry))->toArray($client)['action_url'])->toBe(route('portal.construction.index', $subscription));
    $this->actingAs($client)->put(route('portal.settings.update'), ['locale' => 'fr', 'payment_reminders' => 1, 'construction_updates' => 1])->assertSessionHasNoErrors();
    expect($client->fresh()->portal_notifications['construction_updates'])->toBeTrue();
});

it('persists one database notification and queues the push after publication', function () {
    config(['webpush.vapid.public_key' => 'configured', 'webpush.vapid.private_key' => 'configured']);
    $client = constructionUser('customer');
    $client->updatePushSubscription('https://fcm.googleapis.com/fcm/send/construction-test', 'B'.str_repeat('A', 86), str_repeat('A', 22));
    $subscription = Subscription::factory()->for(Customer::factory()->for($client))->create(['includes_construction' => true]);
    $entry = ConstructionUpdate::factory()->for($subscription)->create();

    $this->actingAs(constructionUser('admin'))->post(route('construction.publish', [$subscription, $entry]))->assertRedirect();
    $this->post(route('construction.publish', [$subscription, $entry]))->assertRedirect();

    expect($client->notifications()->count())->toBe(1);
    expect($client->notifications()->first()->data['action_url'])->toBe(route('portal.construction.index', $subscription));
    $this->assertDatabaseCount('jobs', 1);
    $this->assertDatabaseHas('jobs', ['queue' => 'push']);
});

it('uses publication order rather than draft creation order for client progress', function () {
    Notification::fake();
    $client = constructionUser('customer');
    $subscription = Subscription::factory()->for(Customer::factory()->for($client))->create(['includes_construction' => true]);
    $olderDraft = ConstructionUpdate::factory()->for($subscription)->create(['progress' => 70]);
    $newerDraft = ConstructionUpdate::factory()->for($subscription)->create(['progress' => 40]);
    $this->freezeTime();
    $this->actingAs(constructionUser('admin'))->post(route('construction.publish', [$subscription, $newerDraft]))->assertRedirect();
    $this->post(route('construction.publish', [$subscription, $olderDraft]))->assertRedirect();
    $this->actingAs($client)->get(route('portal.construction.index', $subscription))
        ->assertOk()->assertViewHas('current', fn ($current) => $current->id === $olderDraft->id);
});

it('rejects inconsistent status and progress when drafting and publishing', function (string $status, int $progress) {
    $entry = ConstructionUpdate::factory()->create(['status' => $status, 'progress' => $progress]);
    $payload = [...$entry->only(['title', 'description', 'status', 'progress']), 'work_date' => now()->toDateString()];
    $this->actingAs(constructionUser('admin'))->post(route('construction.store', $entry->subscription), $payload)
        ->assertSessionHasErrors('progress');
    $this->post(route('construction.publish', [$entry->subscription, $entry]))->assertSessionHasErrors('progress');
    expect($entry->fresh()->published_at)->toBeNull();
    $this->assertDatabaseCount('construction_updates', 1);
})->with([['completed', 70], ['delivered', 90], ['not_started', 20]]);

it('accepts an estimated delivery date without a start date', function () {
    $subscription = Subscription::factory()->create(['includes_construction' => true]);
    $this->actingAs(constructionUser('admin'))->post(route('construction.store', $subscription), [
        'title' => 'Préparation', 'description' => 'Préparation du chantier.', 'status' => 'not_started', 'progress' => 0,
        'work_date' => now()->toDateString(), 'started_at' => null, 'estimated_delivery_at' => now()->addMonths(6)->toDateString(),
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($subscription->constructionUpdates()->sole()->estimated_delivery_at->toDateString())->toBe(now()->addMonths(6)->toDateString());
});
