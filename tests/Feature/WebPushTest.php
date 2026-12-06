<?php

use App\Models\Customer;
use App\Models\Installment;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\InstallmentReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use NotificationChannels\WebPush\WebPushChannel;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['webpush.vapid.public_key' => 'configured', 'webpush.vapid.private_key' => 'configured']);
    Http::preventStrayRequests();
});

function pushPayload(string $suffix = 'device'): array
{
    return [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$suffix,
        'keys' => ['p256dh' => 'B'.str_repeat('A', 86), 'auth' => str_repeat('A', 22)],
    ];
}

it('registers a browser only for the authenticated user and supports disabling it', function () {
    $user = User::factory()->create(['status' => 'active']);
    $payload = pushPayload();

    $this->actingAs($user)->postJson(route('push-subscriptions.store'), $payload)->assertNoContent();
    $this->postJson(route('push-subscriptions.store'), $payload)->assertNoContent();
    expect($user->pushSubscriptions()->count())->toBe(1);
    $this->postJson(route('push-subscriptions.status'), ['endpoint' => $payload['endpoint']])->assertExactJson(['enabled' => true]);
    $this->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => $payload['endpoint']])->assertNoContent();
    expect($user->pushSubscriptions()->count())->toBe(0);
});

it('does not transfer or remove a subscription belonging to another account', function () {
    $owner = User::factory()->create(['status' => 'active']);
    $other = User::factory()->create(['status' => 'active']);
    $payload = pushPayload();
    $owner->updatePushSubscription($payload['endpoint'], $payload['keys']['p256dh'], $payload['keys']['auth']);

    $this->actingAs($other)->postJson(route('push-subscriptions.store'), $payload)->assertConflict();
    $this->postJson(route('push-subscriptions.status'), ['endpoint' => $payload['endpoint']])->assertExactJson(['enabled' => false]);
    $this->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => $payload['endpoint']])->assertNoContent();
    expect($owner->pushSubscriptions()->count())->toBe(1);
});

it('rejects untrusted push endpoints', function (string $endpoint) {
    $user = User::factory()->create(['status' => 'active']);
    $payload = [...pushPayload(), 'endpoint' => $endpoint];

    $this->actingAs($user)->postJson(route('push-subscriptions.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('endpoint');
    expect($user->pushSubscriptions()->count())->toBe(0);
})->with(['http://fcm.googleapis.com/send/token', 'https://127.0.0.1/token', 'https://fcm.googleapis.com.attacker.test/token', 'https://fcm.googleapis.com:8443/token']);

it('rejects malformed encryption keys', function () {
    $user = User::factory()->create(['status' => 'active']);
    $payload = pushPayload();
    $payload['keys'] = ['auth' => 'invalid', 'p256dh' => 'invalid'];

    $this->actingAs($user)->postJson(route('push-subscriptions.store'), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors(['keys.auth', 'keys.p256dh']);
    expect($user->pushSubscriptions()->count())->toBe(0);
});

it('requires authentication and completion of the second factor', function () {
    $this->postJson(route('push-subscriptions.store'), pushPayload())->assertUnauthorized();
    $user = User::factory()->create(['status' => 'active']);
    $this->actingAs($user)->withSession(['auth.two_factor_pending' => true])
        ->postJson(route('push-subscriptions.store'), pushPayload())->assertRedirect(route('two-factor.challenge'));
    expect($user->pushSubscriptions()->count())->toBe(0);
});

it('removes the current device on logout without removing other devices', function () {
    $user = User::factory()->create(['status' => 'active']);
    $payload = pushPayload();
    $user->updatePushSubscription(pushPayload('other')['endpoint']);
    $this->actingAs($user)->postJson(route('push-subscriptions.store'), $payload)->assertNoContent();

    $this->post(route('logout'))->assertRedirect(route('login'));

    expect($user->pushSubscriptions()->pluck('endpoint')->all())->toBe([pushPayload('other')['endpoint']]);
});

it('keeps the in-app reminder immediate and queues push delivery separately', function () {
    $user = User::factory()->create(['locale' => 'en', 'status' => 'active']);
    $customer = Customer::factory()->create(['user_id' => $user->id]);
    $subscription = Subscription::factory()->for($customer)->create();
    $installment = Installment::factory()->for($subscription)->create(['amount_due' => 100, 'amount_paid' => 0]);
    $payload = pushPayload();
    $user->updatePushSubscription($payload['endpoint'], $payload['keys']['p256dh'], $payload['keys']['auth']);
    $notification = new InstallmentReminderNotification($installment, 'upcoming', 'reminder-test');

    $user->notify($notification);

    expect($user->notifications()->count())->toBe(1);
    $this->assertDatabaseHas('jobs', ['queue' => 'push']);
    $message = $notification->toWebPush($user, $notification)->toArray();
    expect($message['body'])->toBe('A payment reminder is available. Open your account to view it.');
    expect($message['data'])->toBe(['url' => '/notifications']);
    $installment->update(['amount_paid' => 100]);
    expect($notification->shouldSend($user, WebPushChannel::class))->toBeFalse();
});

it('keeps in-app reminders working when push is not configured', function () {
    config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);
    $user = User::factory()->create(['status' => 'active']);
    $notification = new InstallmentReminderNotification(Installment::factory()->make(), 'upcoming', 'unconfigured');

    expect($notification->via($user))->toBe(['database']);
    $this->actingAs($user)->postJson(route('push-subscriptions.store'), pushPayload())->assertStatus(503);
});
