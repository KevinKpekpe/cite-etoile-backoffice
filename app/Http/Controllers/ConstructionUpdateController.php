<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreConstructionUpdateRequest;
use App\Models\Subscription;
use App\Notifications\ConstructionPublishedNotification;
use App\Services\AuditService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ConstructionUpdateController extends Controller
{
    public function index(Request $request, Subscription $subscription): View
    {
        $this->authorizeSubscription($request, $subscription);
        $staff = ! $request->routeIs('portal.*');
        $updates = $subscription->constructionUpdates()->when(! $staff, fn ($query) => $query->whereNotNull('published_at'))
            ->orderByDesc('publication_order')->orderByDesc('id')->paginate(10);
        $editing = $staff && $request->filled('edit') ? $subscription->constructionUpdates()->whereNull('published_at')->findOrFail($request->integer('edit')) : null;
        $current = $subscription->constructionUpdates()->whereNotNull('published_at')->orderByDesc('publication_order')->orderByDesc('id')->first();

        return view('subscriptions.construction', compact('subscription', 'updates', 'current', 'staff', 'editing'));
    }

    public function store(StoreConstructionUpdateRequest $request, Subscription $subscription, AuditService $audit): RedirectResponse
    {
        abort_unless($subscription->includes_construction, 404);
        $paths = [];
        try {
            foreach ($request->file('photos', []) as $photo) {
                $paths[] = $photo->store('construction/'.$subscription->id, 'local');
            }
            DB::transaction(function () use ($request, $subscription, $audit, $paths): void {
                $update = $subscription->constructionUpdates()->create([
                    ...$request->safe()->except('photos'), 'created_by' => $request->user()->id, 'photos' => $paths,
                ]);
                $audit->record($request->user(), 'construction.drafted', $update, null, $update->getAttributes(), $request);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        return back()->with('status', __('construction.draft_saved'));
    }

    public function update(StoreConstructionUpdateRequest $request, Subscription $subscription, int $update, AuditService $audit): RedirectResponse
    {
        abort_unless($subscription->includes_construction, 404);
        $request->validate(['photos' => ['prohibited']]);
        DB::transaction(function () use ($request, $subscription, $update, $audit): void {
            $entry = $subscription->constructionUpdates()->lockForUpdate()->findOrFail($update);
            abort_if($entry->published_at !== null, 409);
            $old = $entry->getAttributes();
            $entry->update($request->safe()->except('photos'));
            $audit->record($request->user(), 'construction.draft_updated', $entry, $old, $entry->getAttributes(), $request);
        });

        return redirect()->route('construction.index', $subscription)->with('status', __('construction.draft_saved'));
    }

    public function publish(Request $request, Subscription $subscription, int $update, AuditService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $subscription, $update, $audit): void {
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            abort_unless($subscription->includes_construction, 404);
            $entry = $subscription->constructionUpdates()->lockForUpdate()->findOrFail($update);
            if ($entry->published_at !== null) {
                return;
            }
            validator(['progress' => $entry->progress], ['progress' => StoreConstructionUpdateRequest::progressRules($entry->status)], ['progress.in' => __('construction.status_progress_mismatch')])->validate();
            $current = $subscription->constructionUpdates()->whereNotNull('published_at')->orderByDesc('publication_order')->orderByDesc('id')->first();
            if ($current && $entry->progress < $current->progress && blank($entry->regression_reason)) {
                throw ValidationException::withMessages(['publication' => __('construction.regression_required')]);
            }
            $entry->update(['publication_order' => ($subscription->constructionUpdates()->max('publication_order') ?? 0) + 1, 'published_at' => now(), 'published_by' => $request->user()->id]);
            $audit->record($request->user(), 'construction.published', $entry, null, ['progress' => $entry->progress, 'status' => $entry->status], $request);
            $user = $subscription->customer->user;
            if ($user && $user->status === 'active' && ($user->portal_notifications['construction_updates'] ?? true)) {
                $user->notify((new ConstructionPublishedNotification($entry))->afterCommit());
            }
        });

        return back()->with('status', __('construction.published'));
    }

    public function photo(Request $request, Subscription $subscription, int $update, int $photo): BinaryFileResponse
    {
        $this->authorizeSubscription($request, $subscription);
        $entry = $subscription->constructionUpdates()->when($request->routeIs('portal.*'), fn ($query) => $query->whereNotNull('published_at'))->findOrFail($update);
        $path = $entry->photos[$photo] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function authorizeSubscription(Request $request, Subscription $subscription): void
    {
        abort_unless($subscription->includes_construction, 404);
        if ($request->routeIs('portal.*')) {
            abort_unless($request->user()->customer?->id === $subscription->customer_id, 404);
        }
    }
}
