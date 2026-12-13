<x-layouts.app :title="$plot->reference">
    @php
        $commercialLabels = ['available' => 'Disponible', 'reserved' => 'Réservée', 'subscribed' => 'Souscrite', 'blocked' => 'Bloquée', 'unavailable' => 'Indisponible'];
        $financialLabels = ['unpaid' => 'Non payée', 'partially_paid' => 'Partiellement payée', 'paid' => 'Payée'];
        $administrativeLabels = ['not_started' => 'Non démarré', 'in_progress' => 'En cours', 'validated' => 'Validé', 'allocated' => 'Attribué', 'dispute' => 'Litige'];
    @endphp
    <div class="resource-page">
        @if($plot->trashed())
            <div class="record-alert record-alert--danger"><div><strong>{{ __("Parcelle placée en corbeille") }}</strong><p>Supprimée le {{ $plot->deleted_at->format('d/m/Y à H:i') }}.</p></div><div class="resource-heading__actions">@can('plots.restore')<form method="POST" action="{{ route('plots.restore', $plot) }}">@csrf<button class="btn btn-success" type="submit">{{ __("Restaurer") }}</button></form>@endcan @can('plots.force_delete')<form method="POST" action="{{ route('plots.force-delete', $plot) }}" data-confirm="Supprimer définitivement cette parcelle ? Cette action est irréversible.">@csrf @method('DELETE')<button class="btn btn-danger" type="submit">{{ __("Supprimer définitivement") }}</button></form>@endcan</div></div>
        @endif
        <header class="resource-heading"><div><p class="app-kicker">{{ $plot->reference }}</p><h1 class="resource-heading__title">Parcelle {{ $plot->plot_number }}</h1><p class="resource-heading__description">{{ $plot->avenue->neighborhood->name }} · {{ $plot->avenue->name }}</p></div><div class="resource-heading__actions">@if(! $plot->trashed()) @can('subscriptions.create') @if(in_array($plot->commercial_status, ['available', 'reserved'], true) && $plot->subscriptions->whereIn('commercial_status', \App\Models\Subscription::BLOCKING_STATUSES)->isEmpty())<a href="{{ route('subscriptions.create', ['plot_id' => $plot->id]) }}" class="btn btn-primary">{{ __("Créer une souscription") }}</a>@endif @endcan @can('plots.manage')<a href="{{ route('plots.edit', $plot) }}" class="btn btn-outline">{{ __("Modifier") }}</a><form method="POST" action="{{ route('plots.destroy', $plot) }}" data-confirm="Placer cette parcelle en corbeille ?">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit">{{ __("Corbeille") }}</button></form>@endcan @endif</div></header>

        @if($canRelease && auth()->user()->can('plots.manage') && auth()->user()->can('subscriptions.cancel'))
            @if($hasOutstandingRefunds)
                <div class="record-alert record-alert--warning" id="plot-release">
                    <div><strong>{{ __('Remise en vente en attente') }}</strong><p>{{ __('Enregistrez le remboursement intégral avant de remettre cette parcelle en vente.') }}</p></div>
                </div>
            @else
            <section class="form-section" id="plot-release">
                <div class="form-section__header"><div><h2>{{ __('Remettre en vente') }}</h2><p>{{ __('Vérifiez le dossier contractuel et financier avant de rendre la parcelle disponible.') }}</p></div></div>
                <form method="POST" action="{{ route('plots.release', $plot) }}" class="form-section__body">
                    @csrf @method('PATCH')
                    <label class="form-field mb-3">
                        <span class="form-field__label">{{ __('Motif de la remise en vente') }}</span>
                        <textarea name="release_reason" class="form-control" rows="2" maxlength="1000" required>{{ old('release_reason') }}</textarea>
                        @error('release_reason')<span class="form-field__error">{{ $message }}</span>@enderror
                    </label>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="release_confirmed" id="release-confirmed" value="1" required>
                        <label class="form-check-label" for="release-confirmed">{{ __('Je confirme que le dossier permet la remise en vente.') }}</label>
                        @error('release_confirmed')<div class="form-field__error">{{ $message }}</div>@enderror
                    </div>
                    <button class="btn btn-app-primary" type="submit">{{ __('Remettre en vente') }}</button>
                </form>
            </section>
            @endif
        @endif
        <div class="detail-sheet">
            <section class="detail-section"><div class="detail-section__heading"><p class="app-kicker">{{ __("Situation") }}</p><h2>{{ __("Informations de la parcelle") }}</h2></div><dl class="detail-grid"><div><dt>{{ __("Statut commercial") }}</dt><dd><span class="status-badge status-badge--{{ $plot->commercial_status }}">{{ $commercialLabels[$plot->commercial_status] ?? $plot->commercial_status }}</span></dd></div><div><dt>{{ __("Statut financier") }}</dt><dd>{{ $financialLabels[$plot->financial_status] ?? $plot->financial_status }}</dd></div><div><dt>{{ __("Statut administratif") }}</dt><dd>{{ $administrativeLabels[$plot->administrative_status] ?? $plot->administrative_status }}</dd></div><div><dt>{{ __("Superficie") }}</dt><dd>{{ $plot->surface_area ? number_format((float) $plot->surface_area, 2, ',', ' ').' m²' : 'Non renseignée' }}</dd></div><div><dt>{{ __("Dimensions") }}</dt><dd>{{ $plot->width && $plot->length ? $plot->width.' × '.$plot->length.' m' : 'Non renseignées' }}</dd></div><div><dt>{{ __("Prix de base") }}</dt><dd class="record-money">{{ $plot->base_price ? number_format((float) $plot->base_price, 2, ',', ' ').' USD' : 'Non renseigné' }}</dd></div></dl></section>
            <section class="detail-section"><div class="detail-section__heading"><p class="app-kicker">{{ __("Attributions") }}</p><h2>{{ __("Souscriptions et titulaires") }}</h2></div><div class="table-responsive"><table class="table resource-data-table align-middle mb-0"><thead><tr><th>{{ __("Souscription") }}</th><th>{{ __("Client") }}</th><th>{{ __("Formule") }}</th><th>{{ __("Statut") }}</th></tr></thead><tbody>@forelse($plot->subscriptions as $subscription)<tr><td><a href="{{ route('subscriptions.show', $subscription) }}" class="resource-reference">{{ $subscription->subscription_number }}</a></td><td>@if($subscription->customer)<a href="{{ route('customers.show', $subscription->customer) }}" class="resource-row-action">{{ $subscription->customer->first_name }} {{ $subscription->customer->last_name }}</a>@else<span class="text-muted small">—</span>@endif</td><td class="resource-data-table__secondary">{{ $subscription->paymentPlan->name }}</td><td><span class="status-badge status-badge--neutral">{{ $subscription->commercial_status }}</span></td></tr>@empty<tr><td colspan="4"><div class="resource-empty"><strong>{{ __("Aucune attribution") }}</strong><span>{{ __("Cette parcelle n’est liée à aucune souscription.") }}</span></div></td></tr>@endforelse</tbody></table></div></section>
            <section class="detail-section"><div class="detail-section__heading"><p class="app-kicker">{{ __("Traçabilité") }}</p><h2>{{ __("Historique") }}</h2></div><div class="timeline-list">@forelse($history as $entry)<div class="timeline-list__item"><span class="timeline-list__marker"></span><div><strong>{{ $entry->action }}</strong><small>{{ $entry->created_at?->format('d/m/Y H:i') }}</small></div></div>@empty<div class="record-empty">{{ __("Aucun événement enregistré.") }}</div>@endforelse</div></section>
        </div>
    </div>
</x-layouts.app>
