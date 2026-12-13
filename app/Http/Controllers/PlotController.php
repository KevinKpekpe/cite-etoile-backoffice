<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlotRequest;
use App\Models\AuditLog;
use App\Models\Avenue;
use App\Models\Neighborhood;
use App\Models\Plot;
use App\Services\ReferenceGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlotController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'neighborhood_id' => ['nullable', 'integer', 'exists:neighborhoods,id'],
            'avenue_id' => ['nullable', 'integer', 'exists:avenues,id'], 'commercial_status' => ['nullable', 'in:available,reserved,subscribed,blocked,unavailable'],
        ]);
        $plots = Plot::query()->with('avenue.neighborhood')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->where('reference', 'like', "%{$search}%")->orWhere('plot_number', 'like', "%{$search}%")))
            ->when($filters['neighborhood_id'] ?? null, fn ($query, $id) => $query->whereHas('avenue', fn ($query) => $query->where('neighborhood_id', $id)))
            ->when($filters['avenue_id'] ?? null, fn ($query, $id) => $query->where('avenue_id', $id))
            ->when($filters['commercial_status'] ?? null, fn ($query, $status) => $query->where('commercial_status', $status))
            ->latest()->paginate(10)->withQueryString();

        return view('land.plots.index', ['plots' => $plots, 'filters' => $filters, 'neighborhoods' => Neighborhood::query()->orderBy('name')->get(), 'avenues' => Avenue::query()->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return $this->form(new Plot);
    }

    public function store(StorePlotRequest $request, ReferenceGenerator $referenceGenerator): RedirectResponse
    {
        $data = $request->validated();
        if (empty($data['reference'])) {
            $data['reference'] = $referenceGenerator->generate(Plot::class, 'reference', 'plots', 'PLT');
        }

        $plot = Plot::query()->create($data);
        $this->audit($request, 'plot.created', $plot, null, $plot->getAttributes());

        return redirect()->route('plots.show', $plot)->with('status', __('Parcelle créée.'));
    }

    public function show(Plot $plot): View
    {
        $plot->load(['avenue.neighborhood', 'subscriptions.customer', 'subscriptions.paymentPlan']);
        $history = AuditLog::query()->where('entity_type', Plot::class)->where('entity_id', $plot->id)->latest()->get();

        $canRelease = ! $plot->trashed() && $plot->commercial_status !== 'available'
            && ! $plot->blockingSubscriptions()->exists() && $plot->hasClosedSubscriptionHistory();
        $hasOutstandingRefunds = $canRelease && $plot->hasOutstandingRefunds();

        return view('land.plots.show', compact('plot', 'history', 'canRelease', 'hasOutstandingRefunds'));
    }

    public function edit(Plot $plot): View
    {
        return $this->form($plot);
    }

    public function update(StorePlotRequest $request, Plot $plot): RedirectResponse
    {
        $data = $request->validated();
        if (empty($data['reference'])) {
            unset($data['reference']);
        }

        DB::transaction(function () use ($request, $plot, $data): void {
            $plot = Plot::query()->lockForUpdate()->findOrFail($plot->id);
            $status = $plot->blockingSubscriptions()->value('commercial_status');
            $allowed = $status === 'pending' ? ['reserved', 'subscribed'] : ['subscribed'];
            if ($status !== null && ! in_array($data['commercial_status'], $allowed, true)) {
                throw ValidationException::withMessages(['commercial_status' => __('Le statut choisi est incompatible avec la souscription de cette parcelle.')]);
            }

            if ($data['commercial_status'] !== $plot->commercial_status
                && in_array($data['commercial_status'], ['available', 'reserved'], true)
                && $plot->hasClosedSubscriptionHistory()) {
                throw ValidationException::withMessages(['commercial_status' => __('Utilisez l’action Remettre en vente sur la fiche de la parcelle.')]);
            }

            $oldValues = $plot->only(array_keys($data));
            $plot->update($data);
            $this->audit($request, 'plot.updated', $plot, $oldValues, $plot->only(array_keys($data)));
        });

        return redirect()->route('plots.show', $plot)->with('status', __('Parcelle mise à jour.'));
    }

    public function release(Request $request, Plot $plot): RedirectResponse
    {
        abort_unless($request->user()?->can('plots.manage') && $request->user()->can('subscriptions.cancel'), 403);
        $validated = $request->validate([
            'release_reason' => ['required', 'string', 'max:1000'],
            'release_confirmed' => ['accepted'],
        ]);

        DB::transaction(function () use ($request, $plot, $validated): void {
            $plot = Plot::query()->lockForUpdate()->findOrFail($plot->id);
            if ($plot->commercial_status === 'available' || $plot->blockingSubscriptions()->exists() || ! $plot->hasClosedSubscriptionHistory()) {
                throw ValidationException::withMessages(['release_reason' => __('Cette parcelle ne peut pas être remise en vente par cette action.')]);
            }

            if ($plot->hasOutstandingRefunds()) {
                throw ValidationException::withMessages(['release_reason' => __('Enregistrez le remboursement intégral avant de remettre cette parcelle en vente.')]);
            }

            $previousStatus = $plot->commercial_status;
            $plot->update(['commercial_status' => 'available']);
            $this->audit($request, 'plot.released', $plot, ['commercial_status' => $previousStatus], [
                'commercial_status' => 'available',
                'reason' => $validated['release_reason'],
            ]);
        });

        return redirect()->route('plots.show', $plot)->with('status', __('Parcelle remise en vente.'));
    }

    public function destroy(Request $request, Plot $plot): RedirectResponse
    {
        abort_unless($request->user()?->can('plots.manage'), 403);

        return DB::transaction(function () use ($request, $plot): RedirectResponse {
            $plot = Plot::query()->lockForUpdate()->findOrFail($plot->id);
            if ($plot->blockingSubscriptions()->exists()) {
                return back()->with('error', __('Cette parcelle possède une souscription en attente, active ou suspendue et ne peut pas être placée en corbeille.'));
            }

            $plot->delete();
            $this->audit($request, 'plot.deleted', $plot, $plot->only(['reference', 'plot_number']), null);

            return redirect()->route('plots.index')->with('status', __('Parcelle placée en corbeille.'));
        });
    }

    public function trashed(Request $request): View
    {
        abort_unless($request->user()?->can('plots.manage'), 403);

        $plots = Plot::onlyTrashed()
            ->with('avenue.neighborhood')
            ->latest('deleted_at')
            ->paginate(10);

        return view('land.plots.trashed', compact('plots'));
    }

    public function restore(Request $request, Plot $plot): RedirectResponse
    {
        abort_unless($request->user()?->can('plots.restore'), 403);

        $plot->restore();
        $this->audit($request, 'plot.restored', $plot, null, $plot->only(['reference', 'plot_number']));

        return redirect()->route('plots.show', $plot)->with('status', __('Parcelle restaurée avec succès.'));
    }

    public function forceDelete(Request $request, Plot $plot): RedirectResponse
    {
        abort_unless($request->user()?->can('plots.force_delete'), 403);
        abort_if($plot->subscriptions()->exists(), 409, __('Cette parcelle possède un historique de souscriptions et ne peut pas être supprimée définitivement.'));

        $this->audit($request, 'plot.force_deleted', $plot, $plot->only(['reference', 'plot_number']), null);
        $plot->forceDelete();

        return redirect()->route('plots.trashed')->with('status', __('Parcelle supprimée définitivement.'));
    }

    private function form(Plot $plot): View
    {
        return view('land.plots.form', ['plot' => $plot, 'avenues' => Avenue::query()->with('neighborhood')->orderBy('name')->get()]);
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function audit(Request $request, string $action, Plot $plot, ?array $oldValues, ?array $newValues): void
    {
        AuditLog::query()->create(['user_id' => $request->user()?->id, 'action' => $action, 'entity_type' => Plot::class, 'entity_id' => $plot->id, 'old_values' => $oldValues, 'new_values' => $newValues, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent()]);
    }
}
