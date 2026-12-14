<x-layouts.app title="{{ __('Clients') }}">
    @php
        $statusLabels = [
            'prospect' => 'Prospect',
            'active' => 'Actif',
            'settled' => 'Soldé',
            'suspended' => 'Suspendu',
            'archived' => 'Archivé',
        ];
        $hasFilters = filled($filters['search'] ?? null) || filled($filters['status'] ?? null);
    @endphp

    <div class="resource-page">
        <header class="resource-heading">
            <div>
                <p class="app-kicker">{{ __("Gestion commerciale") }}</p>
                <h1 class="resource-heading__title">{{ __("Portefeuille clients") }}</h1>
                <p class="resource-heading__description">{{ __("Recherchez les dossiers souscripteurs et suivez leur situation de paiement.") }}</p>
            </div>
            <div class="resource-heading__actions">
                @can('customers.delete')
                    <a href="{{ route('customers.trashed') }}" class="btn btn-outline-secondary resource-button">{{ __("Corbeille") }}</a>
                @endcan
                @can('customers.create')
                    <a href="{{ route('customers.create') }}" class="btn btn-app-primary resource-button">{{ __("Nouveau client") }}</a>
                @endcan
            </div>
        </header>

        <form method="GET" action="{{ route('customers.index') }}" class="resource-filters">
            <div class="resource-filters__search">
                <label for="customer-search" class="form-label">{{ __("Rechercher") }}</label>
                <input id="customer-search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Nom, téléphone ou numéro client">
            </div>
            <div>
                <label for="customer-status" class="form-label">{{ __("Situation") }}</label>
                <select id="customer-status" name="status" class="form-select">
                    <option value="">{{ __("Tous les statuts") }}</option>
                    <option value="overdue" @selected(($filters['status'] ?? '') === 'overdue')>{{ __("En retard de paiement") }}</option>
                    @foreach($statusLabels as $statusKey => $statusLabel)
                        <option value="{{ $statusKey }}" @selected(($filters['status'] ?? '') === $statusKey)>{{ $statusLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="resource-filters__actions">
                @if($hasFilters)
                    <a href="{{ route('customers.index') }}" class="btn btn-link resource-filter-reset">{{ __("Réinitialiser") }}</a>
                @endif
                <button class="btn btn-app-primary resource-button" type="submit">{{ __("Appliquer") }}</button>
            </div>
        </form>

        <section class="resource-table" aria-labelledby="customer-table-title">
            <div class="resource-table__header">
                <div>
                    <h2 id="customer-table-title">{{ __("Dossiers clients") }}</h2>
                    <p>{{ $customers->total() }} {{ Str::plural('dossier', $customers->total()) }}</p>
                </div>
                @if($hasFilters)
                    <span class="resource-filter-indicator">{{ __("Filtres actifs") }}</span>
                @endif
            </div>

            <div class="table-responsive">
                <table class="table resource-data-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">{{ __("Numéro") }}</th>
                            <th scope="col">{{ __("Client") }}</th>
                            <th scope="col">{{ __("Parcelle(s)") }}</th>
                            <th scope="col">{{ __("Formule(s)") }}</th>
                            <th scope="col">{{ __("Téléphone") }}</th>
                            <th scope="col">{{ __("Statut") }}</th>
                            <th scope="col">{{ __("Situation") }}</th>
                            <th scope="col">{{ __("Responsable") }}</th>
                            <th scope="col" class="text-end">{{ __("Actions") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($customers as $customer)
                            @php
                                $overdueCount = $customer->subscriptions->pluck('installments')->flatten()->where('status', 'overdue')->count();
                                $initials = mb_strtoupper(mb_substr($customer->first_name, 0, 1).mb_substr($customer->last_name, 0, 1));
                            @endphp
                            <tr class="{{ $overdueCount > 0 ? 'resource-data-table__row--attention' : '' }}">
                                <td>
                                    <a class="resource-reference" href="{{ route('customers.show', $customer) }}">{{ $customer->customer_number }}</a>
                                </td>
                                <td>
                                    <div class="resource-identity">
                                        <x-person-avatar class="resource-identity__avatar" :path="$customer->avatar_path" :initials="$initials" />
                                        <span><strong>{{ $customer->first_name }} {{ $customer->last_name }}</strong><small>{{ $customer->email ?: 'Aucun e-mail renseigné' }}</small></span>
                                    </div>
                                </td>
                                <td>
                                    @forelse($customer->subscriptions as $sub)
                                        @if($sub->plot)
                                            <div>
                                                <a class="resource-reference" href="{{ route('plots.show', $sub->plot) }}">
                                                    {{ $sub->plot->reference }}
                                                </a>
                                                @if($sub->plot->avenue?->neighborhood)
                                                    <small class="d-block text-muted" style="font-size: 0.72rem;">{{ $sub->plot->avenue->neighborhood->name }}</small>
                                                @endif
                                            </div>
                                        @endif
                                    @empty
                                        <span class="text-muted small">—</span>
                                    @endforelse
                                </td>
                                <td>
                                    @forelse($customer->subscriptions as $sub)
                                        @if($sub->paymentPlan)
                                            <span class="status-badge status-badge--neutral me-1 mb-1" style="display: inline-block;">
                                                {{ $sub->paymentPlan->name }}
                                            </span>
                                        @endif
                                    @empty
                                        <span class="text-muted small">—</span>
                                    @endforelse
                                </td>
                                <td class="resource-data-table__secondary">{{ $customer->phone }}</td>
                                <td><span class="status-badge status-badge--{{ $customer->status }}">{{ __('statuses.'.$customer->status) }}</span></td>
                                <td>
                                    @if($overdueCount > 0)
                                        <span class="status-badge status-badge--danger">{{ $overdueCount }} {{ Str::plural('impayé', $overdueCount) }}</span>
                                    @else
                                        <span class="status-badge status-badge--neutral">{{ __("À jour") }}</span>
                                    @endif
                                </td>
                                <td class="resource-data-table__secondary">
                                    {{ $customer->assignedAgent ? $customer->assignedAgent->first_name.' '.$customer->assignedAgent->last_name : 'Non attribué' }}
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-2 align-items-center justify-content-end">
                                        <a href="{{ route('customers.show', $customer) }}" class="btn btn-sm btn-outline-secondary py-1 px-2" title="Voir le dossier">
                                            {{ __("Voir") }}
                                        </a>
                                        @can('customers.manage')
                                            <a href="{{ route('customers.edit', $customer) }}" class="btn btn-sm btn-outline-primary py-1 px-2" title="{{ __('Modifier le client') }}">
                                                {{ __("Modifier") }}
                                            </a>
                                        @endcan
                                        @can('customers.delete')
                                            @if($customer->subscriptions->whereIn('commercial_status', \App\Models\Subscription::BLOCKING_STATUSES)->isNotEmpty())
                                                <span class="status-badge status-badge--pending" title="{{ __('Mise en corbeille indisponible') }}">{{ __('Souscription en cours') }}</span>
                                            @else
                                            <form method="POST" action="{{ route('customers.destroy', $customer) }}" class="d-inline" data-confirm="{{ __('Placer ce client en corbeille ?') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger py-1 px-2">
                                                    {{ __("Mettre en corbeille") }}
                                                </button>
                                            </form>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9">
                                    <div class="resource-empty">
                                        <strong>{{ __("Aucun client trouvé") }}</strong>
                                        <span>{{ $hasFilters ? 'Modifiez ou réinitialisez les critères de recherche.' : 'Les dossiers clients apparaîtront ici après leur création.' }}</span>
                                        @if($hasFilters)
                                            <a href="{{ route('customers.index') }}">Afficher tous les clients</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if($customers->hasPages())
            <div class="resource-pagination">{{ $customers->links() }}</div>
        @endif
    </div>
</x-layouts.app>
