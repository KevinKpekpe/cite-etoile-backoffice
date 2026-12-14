<x-layouts.app :title="$subscription->subscription_number">
    @php
        $isClosed = in_array($subscription->commercial_status, ['completed', 'cancelled', 'terminated'], true);
        $canPay = $subscription->commercial_status === 'active' && $subscription->financial_status !== 'paid' && !$isClosed;
        $commercialStatusLabels = [
            'pending' => 'En attente',
            'active' => 'En cours',
            'suspended' => 'Suspendue',
            'cancelled' => 'Annulée',
            'terminated' => 'Résiliée',
            'completed' => 'Terminée',
        ];
    @endphp

    <div class="customer-record">

        @if(in_array($subscription->commercial_status, ['cancelled', 'terminated'], true))
            <div class="record-alert record-alert--danger">
                <div><strong>Souscription {{ $subscription->commercial_status === 'cancelled' ? 'annulée' : 'résiliée' }}</strong><p>{{ __("Aucun encaissement n’est possible sur ce dossier.") }}</p></div>
            </div>
        @elseif($subscription->commercial_status === 'pending')
            <div class="record-alert record-alert--warning">
                <div><strong>{{ __("En attente du premier versement") }}</strong><p>{{ __("La parcelle est réservée. La souscription sera activée dès réception de l’acompte.") }}</p></div>
                @can('payments.create')
                    <a href="{{ route('payments.create', $subscription) }}" class="btn btn-app-primary resource-button">{{ __("Encaisser l’acompte") }}</a>
                @endcan
            </div>
        @elseif($subscription->commercial_status === 'active' && $subscription->duration_months > 0 && $nextInstallment)
            <div class="record-alert record-alert--info">
                <div>
                    <strong>Prochaine échéance : {{ $nextInstallment->due_date->translatedFormat('d F Y') }}</strong>
                    <p>{{ number_format((float) $nextInstallment->amount_due, 2, ',', ' ') }} USD attendus · solde total {{ number_format((float) $subscription->balance, 2, ',', ' ') }} USD</p>
                </div>
                @can('payments.create')
                    <a href="{{ route('payments.create', $subscription) }}" class="btn btn-app-primary resource-button">{{ __("Encaisser le paiement") }}</a>
                @endcan
            </div>
        @endif

        <header class="record-heading">
            <div class="record-heading__identity">
                <span class="record-heading__avatar" aria-hidden="true"><i class="bi bi-file-earmark-check"></i></span>
                <div>
                    <p class="app-kicker">{{ $subscription->subscription_number }}</p>
                    <h1>{{ $subscription->customer ? ($subscription->customer->first_name . ' ' . $subscription->customer->last_name) : 'Client non renseigné' }}</h1>
                    <p>{{ $subscription->plot?->reference }} · {{ $subscription->plot?->avenue?->neighborhood?->name }}</p>
                </div>
            </div>
            <div class="resource-heading__actions">
                @if($canEditReservation)
                    <a href="{{ route('subscriptions.reservation.edit', $subscription) }}" class="btn btn-outline-secondary resource-button">
                        <i class="bi bi-pencil" aria-hidden="true"></i>{{ __('Modifier la réservation') }}
                    </a>
                @endif
                @if($subscription->customer)
                    @can('customers.view')
                        <a href="{{ route('customers.show', $subscription->customer) }}" class="btn btn-outline-secondary resource-button">{{ __("Fiche client") }}</a>
                    @endcan
                @endif
                @can('installments.view')
                    <a href="{{ route('subscriptions.installments.index', $subscription) }}" class="btn btn-outline-secondary resource-button">{{ __("Échéancier") }}</a>
                @endcan
                @if($canPay)
                    @can('payments.create')
                        <a href="{{ route('payments.create', $subscription) }}" class="btn btn-app-primary resource-button">{{ __("Encaisser") }}</a>
                    @endcan
                @endif
            </div>
        </header>

        @if(in_array($subscription->commercial_status, ['active', 'suspended'], true))
            @can('subscriptions.update')
                @can('subscriptions.cancel')
                    <form method="POST" action="{{ route('subscriptions.status', $subscription) }}" data-confirm="{{ __('Confirmer la résiliation de cette souscription ?') }}" class="mb-3">
                        @csrf @method('PATCH')
                        <input type="hidden" name="commercial_status" value="terminated">
                        <button class="btn btn-outline-danger resource-button" type="submit">{{ __('Résilier la souscription') }}</button>
                        @error('commercial_status')<span class="form-field__error" role="alert">{{ $message }}</span>@enderror
                    </form>
                @endcan
            @endcan
        @endif

        @if($canRecordRefund && ($refundableAmounts !== [] || $subscription->refunds->isNotEmpty()))
            <section class="form-section" id="subscription-refunds">
                <div class="form-section__header">
                    <div><h2>{{ __('Remboursement du client') }}</h2><p>{{ __('Enregistrez ici un remboursement déjà versé au client.') }}</p></div>
                </div>
                <div class="form-section__body">
                    @foreach($subscription->refunds as $refund)
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <strong>{{ number_format((float) $refund->amount, 2, ',', ' ') }} {{ $refund->currency }}</strong>
                            <span>{{ $refund->refunded_on->format('d/m/Y') }} · {{ __('payment_methods.'.$refund->method) }} · {{ $refund->reference }}</span>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('subscriptions.refunds.proof', [$subscription, $refund]) }}">{{ __('Télécharger le justificatif') }}</a>
                        </div>
                    @endforeach

                    @if($refundableAmounts !== [])
                        <form method="POST" action="{{ route('subscriptions.refunds.store', $subscription) }}#subscription-refunds" enctype="multipart/form-data">
                            @csrf
                            <div class="form-grid form-grid--three">
                                <label class="form-field">
                                    <span class="form-field__label">{{ __('Devise et solde remboursable') }}</span>
                                    <select class="form-select" name="refund_currency" required>
                                        @foreach($refundableAmounts as $currency => $amount)
                                            <option value="{{ $currency }}" @selected(old('refund_currency') === $currency)>{{ $currency }} · {{ number_format($amount / 100, 2, ',', ' ') }}</option>
                                        @endforeach
                                    </select>
                                    @error('refund_currency')<span class="form-field__error">{{ $message }}</span>@enderror
                                </label>
                                <label class="form-field">
                                    <span class="form-field__label">{{ __('Montant remboursé') }}</span>
                                    <input class="form-control" type="number" name="refund_amount" min="0.01" step="0.01" value="{{ old('refund_amount', count($refundableAmounts) === 1 ? number_format(reset($refundableAmounts) / 100, 2, '.', '') : '') }}" required>
                                    @error('refund_amount')<span class="form-field__error">{{ $message }}</span>@enderror
                                </label>
                                <label class="form-field">
                                    <span class="form-field__label">{{ __('Date du remboursement') }}</span>
                                    <input class="form-control" type="date" name="refunded_on" value="{{ old('refunded_on', now()->toDateString()) }}" required>
                                    @error('refunded_on')<span class="form-field__error">{{ $message }}</span>@enderror
                                </label>
                                <label class="form-field">
                                    <span class="form-field__label">{{ __('Mode de paiement') }}</span>
                                    <select class="form-select" name="refund_method" required>
                                        @foreach(\App\Models\SubscriptionRefund::METHODS as $method)
                                            <option value="{{ $method }}" @selected(old('refund_method') === $method)>{{ __('payment_methods.'.$method) }}</option>
                                        @endforeach
                                    </select>
                                    @error('refund_method')<span class="form-field__error">{{ $message }}</span>@enderror
                                </label>
                                <label class="form-field">
                                    <span class="form-field__label">{{ __('Référence du remboursement') }}</span>
                                    <input class="form-control" name="refund_reference" maxlength="150" value="{{ old('refund_reference') }}" required>
                                    @error('refund_reference')<span class="form-field__error">{{ $message }}</span>@enderror
                                </label>
                                <label class="form-field">
                                    <span class="form-field__label">{{ __('Justificatif du remboursement') }}</span>
                                    <input class="form-control" type="file" name="refund_proof" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                                    @error('refund_proof')<span class="form-field__error">{{ $message }}</span>@enderror
                                </label>
                            </div>
                            <div class="form-actions"><button class="btn btn-app-primary" type="submit">{{ __('Enregistrer le remboursement') }}</button></div>
                        </form>
                    @elseif($subscription->plot && $subscription->plot->commercial_status !== 'available')
                        @can('plots.manage')
                            @can('subscriptions.cancel')
                                <a class="btn btn-outline-secondary" href="{{ route('plots.show', $subscription->plot) }}#plot-release">{{ __('Vérifier la remise en vente') }}</a>
                            @endcan
                        @endcan
                    @endif
                </div>
            </section>
        @endif
        @if($subscription->includes_construction)
            <div class="resource-heading__actions"><a class="btn btn-outline" href="{{ route('construction.index', $subscription) }}"><i class="bi bi-building" aria-hidden="true"></i>{{ __('construction.title') }}</a></div>
        @endif

        <div class="record-metrics record-metrics--bordered">
            <div>
                <span>{{ __("Montant contractuel") }}</span>
                <strong>{{ number_format((float) $subscription->contract_total, 2, ',', ' ') }} <small>USD</small></strong>
                <small>{{ $subscription->paymentPlan->name }}</small>
            </div>
            <div class="record-metric--success">
                <span>{{ __("Montant encaissé") }}</span>
                <strong>{{ number_format((float) $subscription->amount_paid, 2, ',', ' ') }} <small>USD</small></strong>
                <small>{{ $subscription->payments->count() }} paiement(s)</small>
            </div>
            <div class="{{ (float) $subscription->balance > 0 ? 'record-metric--danger' : 'record-metric--success' }}">
                <span>{{ __("Solde restant") }}</span>
                <strong>{{ number_format((float) $subscription->balance, 2, ',', ' ') }} <small>USD</small></strong>
                <small>{{ $subscription->installments->count() }} échéance(s)</small>
            </div>
        </div>

        @if($settlement !== null)
            <section class="resource-table" aria-labelledby="settlement-title">
                <div class="resource-table__header">
                    <div><h2 id="settlement-title">{{ __('Règlement et avancement du dossier') }}</h2><p>{{ __('Vérifiez les soldes et les éléments restant à traiter avant la clôture.') }}</p></div>
                    @if($settlement['financially_settled'])
                        <span class="status-badge status-badge--active">{{ __('Financièrement soldée') }}</span>
                    @elseif($settlement['plot_balance'] <= 0)
                        <span class="status-badge status-badge--pending">{{ __('Prix de la parcelle réglé') }}</span>
                    @endif
                </div>
                <div class="form-section__body">
                    <dl class="detail-grid mb-0">
                        <div><dt>{{ __('Solde de la parcelle') }}</dt><dd>{{ number_format($settlement['plot_balance'], 2, ',', ' ') }} USD</dd></div>
                        <div><dt>{{ __('Solde des frais établis') }}</dt><dd>{{ number_format($settlement['ancillary_balance'], 2, ',', ' ') }} USD</dd></div>
                        <div>
                            <dt>{{ __('Dossier contrat') }}</dt>
                            <dd>{{ $subscription->contract?->status === 'signed' ? __('statuses.signed') : __('Signature à vérifier') }}</dd>
                            @if($subscription->contract?->status === 'signed' && !$subscription->contract?->document_path)
                                <small class="resource-cell-note">{{ __('Aucun PDF joint') }}</small>
                            @endif
                        </div>
                        @if($subscription->includes_construction)
                            <div>
                                <dt>{{ __('construction.title') }}</dt>
                                <dd>{{ $settlement['construction_status'] ? __('construction.'.$settlement['construction_status']) : __('Aucun avancement publié') }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
                <div class="table-responsive">
                    <table class="table resource-data-table align-middle mb-0">
                        <thead><tr><th>{{ __('Frais connexes') }}</th><th class="text-end">{{ __('Solde') }}</th><th>{{ __('Statut') }}</th></tr></thead>
                        <tbody>
                            @foreach($settlement['fee_groups'] as $feeGroup)
                                <tr>
                                    <td>{{ $feeGroup['label'] }}</td>
                                    <td class="text-end record-money">
                                        {{ $feeGroup['missing'] && $feeGroup['balance'] <= 0 ? '—' : number_format($feeGroup['balance'], 2, ',', ' ').' USD' }}
                                    </td>
                                    <td>
                                        @if($feeGroup['missing'])
                                            <span class="status-badge status-badge--pending">{{ __('À établir') }}</span>
                                        @elseif($feeGroup['balance'] > 0)
                                            <span class="status-badge status-badge--pending">{{ __('Reste à payer') }}</span>
                                        @else
                                            <span class="status-badge status-badge--active">{{ __('Réglé') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <div class="detail-sheet">
            <section class="detail-section">
                <div class="detail-section__heading"><p class="app-kicker">{{ __("Contrat") }}</p><h2>{{ __("Conditions figées") }}</h2></div>
                <dl class="detail-grid">
                    <div><dt>{{ __("Formule") }}</dt><dd>{{ $subscription->paymentPlan->name }} @if($subscription->includes_construction)<span class="status-badge status-badge--active"><i class="bi bi-building me-1" aria-hidden="true"></i>{{ __('construction.included') }}</span>@endif</dd></div>
                    <div><dt>{{ __("Type de règlement") }}</dt><dd>{{ $subscription->duration_months > 0 ? 'Paiement échelonné' : 'Paiement comptant' }}</dd></div>
                    <div><dt>Mensualité</dt><dd>{{ $subscription->duration_months > 0 ? number_format((float) $subscription->monthly_amount, 2, ',', ' ').' USD' : 'Non applicable' }}</dd></div>
                    <div><dt>{{ __("Durée") }}</dt><dd>{{ $subscription->duration_months > 0 ? $subscription->duration_months.' mois' : 'Comptant' }}</dd></div>
                    <div><dt>{{ __("Date de souscription") }}</dt><dd>{{ $subscription->subscription_date?->format('d/m/Y') }}</dd></div>
                    <div><dt>{{ __("Début de l’échéancier") }}</dt><dd>{{ $subscription->start_date?->format('d/m/Y') }}</dd></div>
                </dl>
            </section>

            <section class="detail-section">
                <div class="detail-section__heading"><p class="app-kicker">{{ __("Suivi") }}</p><h2>{{ __("Statuts du dossier") }}</h2></div>
                <div>
                    <dl class="detail-grid">
                        <div><dt>{{ __("Commercial") }}</dt><dd><span class="status-badge status-badge--{{ $subscription->commercial_status }}">{{ __('statuses.'.$subscription->commercial_status) }}</span></dd></div>
                        <div><dt>{{ __("Financier") }}</dt><dd>{{ __('statuses.'.$subscription->financial_status) }}</dd></div>
                        <div><dt>{{ __("Administratif") }}</dt><dd>{{ __('statuses.'.$subscription->administrative_status) }}</dd></div>
                    </dl>
                    @if(auth()->user()?->hasRole('admin') || auth()->user()?->hasRole('super_admin'))
                        @can('subscriptions.update')
                            <details class="record-disclosure" @if($errors->has('commercial_status')) open @endif>
                                <summary>{{ __("Modifier le statut commercial") }}</summary>
                                <form method="POST" action="{{ route('subscriptions.status', $subscription) }}" class="record-inline-form">
                                    @csrf
                                    @method('PATCH')
                                    <select name="commercial_status" class="form-select">
                                        @foreach(['pending', 'active', 'suspended', 'cancelled', 'terminated', 'completed'] as $status)
                                            @continue(in_array($status, ['cancelled', 'terminated'], true) && ! auth()->user()->can('subscriptions.cancel'))
                                            <option value="{{ $status }}" @selected($subscription->commercial_status === $status)>{{ $commercialStatusLabels[$status] }}</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-app-primary resource-button" type="submit">{{ __("Mettre à jour") }}</button>
                                </form>
                                @error('commercial_status')<p class="form-field__error mb-0" role="alert">{{ $message }}</p>@enderror
                            </details>
                        @endcan
                    @endif
                </div>
            </section>

            <section class="detail-section">
                <div class="detail-section__heading"><p class="app-kicker">{{ __("Document") }}</p><h2>{{ __("Dossier contrat") }}</h2></div>
                <div>
                    @if($subscription->contract)
                        <dl class="detail-grid mb-3">
                            <div><dt>{{ __("Numéro") }}</dt><dd class="font-monospace">{{ $subscription->contract->contract_number }}</dd></div>
                            <div><dt>{{ __("Statut") }}</dt><dd>{{ __('statuses.'.$subscription->contract->status) }}</dd></div>
                            <div><dt>{{ __("Date de signature") }}</dt><dd>{{ $subscription->contract->signed_at?->format('d/m/Y') ?? 'Non signée' }}</dd></div>
                        </dl>
                        @if($subscription->contract->document_path)
                            @can('documents.download')
                                <a href="{{ route('subscriptions.contract.download', [$subscription, $subscription->contract]) }}" class="resource-reference">{{ __("Télécharger le contrat") }}</a>
                            @endcan
                        @endif
                    @else
                        <p class="record-empty-copy">{{ __("Aucun contrat n’est actuellement attaché à cette souscription.") }}</p>
                    @endif

                    @can('subscriptions.update')
                        @if($previewDate !== null)
                            <a class="resource-reference d-block mb-2" href="#contract-preview">{{ __('Vérifier l’aperçu du contrat') }}</a>
                        @endif
                        @error('contract_fees')<p class="form-field__error" role="alert">{{ $message }}</p>@enderror
                        @error('signed_at')<p class="form-field__error" role="alert">{{ $message }}</p>@enderror
                        <form method="POST" enctype="multipart/form-data" action="{{ route('subscriptions.contract.store', $subscription) }}" class="record-upload">
                            @csrf
                            <input type="date" name="signed_at" value="{{ old('signed_at', $previewDate ?? $subscription->contract?->signed_at?->format('Y-m-d')) }}" class="form-control" aria-label="{{ __('Date de signature') }}">
                            <select name="status" class="form-select" aria-label="Statut du contrat">
                                @foreach(['draft', 'signed', 'cancelled', 'archived'] as $status)
                                    <option value="{{ $status }}" @selected(old('status', $subscription->contract?->status) === $status)>{{ __('statuses.'.$status) }}</option>
                                @endforeach
                            </select>
                            <input type="file" name="document" accept=".pdf" class="form-control" aria-label="Document PDF">
                            <button class="btn btn-app-primary resource-button" type="submit">{{ __("Enregistrer") }}</button>
                        </form>
                    @endcan
                </div>
            </section>
        </div>

        @if($previewDate !== null)
            <section class="resource-table" id="contract-preview" aria-labelledby="contract-preview-title">
                <div class="resource-table__header">
                    <div><h2 id="contract-preview-title">{{ __('Aperçu du contrat avant signature') }}</h2><p>{{ __('Vérifiez les montants et échéances avant d’enregistrer le contrat comme signé.') }}</p></div>
                </div>
                <div class="form-section__body">
                    <form method="GET" action="{{ route('subscriptions.show', $subscription) }}#contract-preview" class="d-flex flex-wrap align-items-end gap-2 mb-3">
                        <label class="form-field">
                            <span class="form-field__label">{{ __('Date prévue de signature') }}</span>
                            <input class="form-control" type="date" name="preview_date" value="{{ old('preview_date', $previewDate) }}" required>
                            @error('preview_date')<span class="form-field__error">{{ $message }}</span>@enderror
                        </label>
                        <button class="btn btn-outline-secondary resource-button" type="submit">{{ __('Actualiser l’aperçu') }}</button>
                    </form>
                    <dl class="detail-grid mb-0">
                        <div><dt>{{ __('Prix de la parcelle') }}</dt><dd>{{ number_format((float) $subscription->contract_total, 2, ',', ' ') }} USD</dd></div>
                        <div><dt>{{ __('Déjà encaissé sur la parcelle') }}</dt><dd>{{ number_format((float) $subscription->amount_paid, 2, ',', ' ') }} USD</dd></div>
                        <div><dt>{{ __('Solde de la parcelle') }}</dt><dd>{{ number_format((float) $subscription->balance, 2, ',', ' ') }} USD</dd></div>
                        @if($subscription->duration_months > 0)
                            <div><dt>{{ __('Échéancier de la parcelle') }}</dt><dd>{{ __(':count mois', ['count' => $subscription->duration_months]) }} · {{ number_format((float) $subscription->monthly_amount, 2, ',', ' ') }} USD/{{ __('mois') }}</dd></div>
                        @endif
                        @if($nextInstallment)
                            <div><dt>{{ __('Prochaine échéance de la parcelle') }}</dt><dd>{{ $nextInstallment->due_date->format('d/m/Y') }} · {{ number_format((float) $nextInstallment->balance, 2, ',', ' ') }} USD</dd></div>
                        @endif
                        <div><dt>{{ __('Paiement de l’aménagement') }}</dt><dd>{{ $subscription->development_payment_mode === 'monthly' ? __('Mensualités sur 36 mois') : __('Montant total') }}</dd></div>
                        @if($contractPreview !== [])
                            <div><dt>{{ __('Total estimé des frais à la signature') }}</dt><dd>{{ number_format(array_sum(array_column($contractPreview, 'total_cents')) / 100, 2, ',', ' ') }} USD</dd></div>
                        @endif
                    </dl>
                    @if($contractPreviewError)
                        <p class="form-field__error mt-3 mb-0" role="alert">{{ $contractPreviewError }}</p>
                    @endif
                </div>
                @if($contractPreview !== [])
                    <div class="table-responsive">
                        <table class="table resource-data-table align-middle mb-0">
                            <thead><tr><th>{{ __('Frais') }}</th><th>{{ __('Échéance') }}</th><th class="text-end">{{ __('Montant par échéance') }}</th><th class="text-end">{{ __('Total') }}</th></tr></thead>
                            <tbody>
                                @foreach($contractPreview as $line)
                                    <tr>
                                        <td><strong>{{ $line['type']->name }}</strong>@if($line['count'] > 1)<small class="resource-cell-note">{{ __(':count mensualités', ['count' => $line['count']]) }}</small>@endif</td>
                                        <td>{{ $line['first_due']->format('d/m/Y') }}@if($line['count'] > 1) – {{ $line['last_due']->format('d/m/Y') }}@endif</td>
                                        <td class="text-end">{{ number_format((float) $line['amount'], 2, ',', ' ') }} USD</td>
                                        <td class="text-end">{{ number_format($line['total_cents'] / 100, 2, ',', ' ') }} USD</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="resource-heading__description px-3 py-2 mb-0">{{ __('Le bornage est facturé séparément lorsqu’il est réalisé.') }}</p>
                @endif
            </section>
        @endif

        <section class="resource-table" aria-labelledby="ancillary-fees-title">
            <div class="resource-table__header">
                <div><h2 id="ancillary-fees-title">{{ __("Frais connexes") }}</h2><p>{{ $subscription->ancillaryFees->count() }} frais ou échéance(s) enregistrés</p></div>
                @if(!$subscription->ancillaryFees->contains('fee_type', 'survey') && !in_array($subscription->commercial_status, ['cancelled', 'terminated'], true))
                    @can('subscriptions.update')
                        <form method="POST" action="{{ route('subscriptions.bornage.realize', $subscription) }}">
                            @csrf
                            <button class="btn btn-outline-secondary resource-button" type="submit">{{ __("Marquer le bornage réalisé") }}</button>
                        </form>
                    @endcan
                @endif
            </div>
            <div class="table-responsive">
                <table class="table resource-data-table align-middle mb-0">
                    <thead><tr><th>{{ __("Frais") }}</th><th>{{ __("Échéance") }}</th><th class="text-end">{{ __("Montant") }}</th><th class="text-end">{{ __("Payé") }}</th><th class="text-end">{{ __("Solde") }}</th><th>{{ __("Statut") }}</th><th class="text-end">{{ __("Action / reçu") }}</th></tr></thead>
                    <tbody>
                        @forelse($subscription->ancillaryFees as $fee)
                            <tr>
                                <td><strong>{{ $fee->label() }}</strong>@if($fee->fee_type === 'development' && $subscription->development_payment_mode === 'monthly')<small class="d-block text-muted">Mensualité {{ $fee->installment_number }} sur 36</small>@endif</td>
                                <td class="resource-data-table__secondary">{{ $fee->due_date->format('d/m/Y') }}</td>
                                <td class="record-money text-end">{{ number_format((float) $fee->amount_due, 2, ',', ' ') }} USD</td>
                                <td class="record-money text-end">{{ number_format((float) $fee->amount_paid, 2, ',', ' ') }} USD</td>
                                <td class="record-money text-end">{{ number_format((float) $fee->balance, 2, ',', ' ') }} USD</td>
                                <td><span class="status-badge status-badge--{{ $fee->status === 'paid' ? 'active' : ($fee->status === 'overdue' ? 'danger' : 'neutral') }}">{{ __('statuses.'.$fee->status) }}</span></td>
                                <td class="text-end">
                                    @if((float) $fee->balance > 0)
                                        @can('payments.create')<a href="{{ route('payments.ancillary.create', $fee) }}" class="btn btn-sm btn-outline-secondary">{{ __("Encaisser") }}</a>@endcan
                                    @endif
                                    @foreach($fee->payments->where('status', 'validated') as $feePayment)
                                        @if($feePayment->receipt)
                                            @can('receipts.download')<a href="{{ route('receipts.download', $feePayment->receipt) }}" class="resource-reference ms-2">{{ $feePayment->receipt->receipt_number }}</a>@endcan
                                        @endif
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><div class="resource-empty"><strong>{{ __("Aucun frais connexe généré") }}</strong><span>{{ __("Les frais cadastraux et d’aménagement apparaîtront à la signature du contrat. Le bornage sera ajouté quand sa réalisation sera enregistrée.") }}</span></div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="resource-table" aria-labelledby="subscription-payments-title">
            <div class="resource-table__header">
                <div><h2 id="subscription-payments-title">{{ __("Paiements et reçus") }}</h2><p>{{ $subscription->payments->count() }} versement(s) enregistré(s)</p></div>
            </div>
            <div class="table-responsive">
                <table class="table resource-data-table align-middle mb-0">
                    <thead><tr><th>{{ __("Référence") }}</th><th>{{ __("Date") }}</th><th>{{ __("Mode") }}</th><th class="text-end">{{ __("Montant") }}</th><th class="text-end">{{ __("Reçu") }}</th></tr></thead>
                    <tbody>
                        @forelse($subscription->payments as $payment)
                            <tr>
                                <td><a href="{{ route('payments.show', $payment) }}" class="resource-reference">{{ $payment->payment_reference }}</a>@if($payment->ancillaryFee)<small class="d-block text-muted">{{ $payment->ancillaryFee->label() }}</small>@endif</td>
                                <td class="resource-data-table__secondary">{{ $payment->payment_date->format('d/m/Y H:i') }}</td>
                                <td class="resource-data-table__secondary">{{ __('payment_methods.'.$payment->payment_method) }}</td>
                                <td class="record-money text-end">{{ number_format((float) $payment->amount, 2, ',', ' ') }} {{ $payment->currency }}</td>
                                <td class="text-end">
                                    @if($payment->receipt)
                                        @can('receipts.download')
                                            <a href="{{ route('receipts.download', $payment->receipt) }}" class="btn btn-sm btn-outline-secondary">{{ __("Télécharger") }}</a>
                                        @endcan
                                    @else
                                        <span class="text-muted small">{{ __("Non généré") }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="resource-empty"><strong>{{ __("Aucun paiement enregistré") }}</strong><span>{{ __("Les versements associés à cette souscription apparaîtront ici.") }}</span></div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
