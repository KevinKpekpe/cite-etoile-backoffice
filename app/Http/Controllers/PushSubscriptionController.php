<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePushSubscriptionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use NotificationChannels\WebPush\PushSubscription;

class PushSubscriptionController extends Controller
{
    public function store(StorePushSubscriptionRequest $request): Response
    {
        abort_unless(config('webpush.vapid.public_key') && config('webpush.vapid.private_key'), 503);
        $values = $request->validated();
        $user = $request->user();
        $existing = PushSubscription::findByEndpoint($values['endpoint']);
        abort_if($existing && ! $user->ownsPushSubscription($existing), 409);

        $user->updatePushSubscription($values['endpoint'], $values['keys']['p256dh'], $values['keys']['auth'], 'aes128gcm');
        $request->session()->put('push_endpoint', $values['endpoint']);

        return response()->noContent();
    }

    public function status(Request $request): JsonResponse
    {
        $values = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);
        $enabled = $request->user()->pushSubscriptions()->where('endpoint', $values['endpoint'])->exists();

        if ($enabled) {
            $request->session()->put('push_endpoint', $values['endpoint']);
        }

        return response()->json(['enabled' => $enabled]);
    }

    public function destroy(Request $request): Response
    {
        $values = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);
        $request->user()->deletePushSubscription($values['endpoint']);
        $request->session()->forget('push_endpoint');

        return response()->noContent();
    }
}
