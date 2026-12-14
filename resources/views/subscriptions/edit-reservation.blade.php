<x-layouts.app :title="__('Modifier la réservation')">
    <div class="form-page">
        <header class="resource-heading">
            <div>
                <p class="app-kicker">{{ $subscription->subscription_number }}</p>
                <h1 class="resource-heading__title">{{ __('Modifier la réservation') }}</h1>
                <p class="resource-heading__description">{{ $subscription->customer?->first_name }} {{ $subscription->customer?->last_name }}</p>
            </div>
            <a href="{{ route('subscriptions.show', $subscription) }}" class="btn btn-outline-secondary resource-button">{{ __('Retour à la souscription') }}</a>
        </header>

        <form method="POST" action="{{ route('subscriptions.reservation.update', $subscription) }}" class="form-page__content" data-reservation-edit>
            @csrf @method('PATCH')
            <section class="form-section">
                <div class="form-section__header"><div><h2>{{ __('Parcelle et conditions') }}</h2><p>{{ __('Vérifiez les conditions avant d’enregistrer la modification.') }}</p></div></div>
                <div class="form-section__body">
                    <div class="form-grid">
                        <label class="form-field">
                            <span class="form-field__label">{{ __('Parcelle') }}</span>
                            <select name="plot_id" class="form-select" required>
                                <option value="{{ $subscription->plot_id }}" @selected((int) old('plot_id', $subscription->plot_id) === $subscription->plot_id)>{{ $subscription->plot?->reference ?? '—' }} · {{ __('Parcelle actuelle') }}</option>
                                @foreach($plots as $plot)
                                    <option value="{{ $plot->id }}" @selected((int) old('plot_id') === $plot->id)>{{ $plot->reference }}</option>
                                @endforeach
                            </select>
                            @error('plot_id')<span class="form-field__error">{{ $message }}</span>@enderror
                        </label>
                        <label class="form-field">
                            <span class="form-field__label">{{ __('Formule') }}</span>
                            <select name="payment_plan_id" class="form-select" required>
                                <option value="{{ $subscription->payment_plan_id }}" data-price="{{ $subscription->contract_total }}" data-monthly="{{ $subscription->monthly_amount }}" data-duration="{{ $subscription->duration_months }}" @selected((int) old('payment_plan_id', $subscription->payment_plan_id) === $subscription->payment_plan_id)>{{ $subscription->paymentPlan?->name ?? '—' }} · {{ __('Conditions actuelles') }}</option>
                                @foreach($plans as $plan)
                                    <option value="{{ $plan->id }}" data-price="{{ $plan->total_price }}" data-monthly="{{ $plan->monthly_amount }}" data-duration="{{ $plan->duration_months }}" @selected((int) old('payment_plan_id') === $plan->id)>{{ $plan->name }}</option>
                                @endforeach
                            </select>
                            @error('payment_plan_id')<span class="form-field__error">{{ $message }}</span>@enderror
                        </label>
                        <x-auth-input name="start_date" :label="__('Début de l’échéancier')" type="date" :value="old('start_date', $subscription->start_date->format('Y-m-d'))" required />
                        <x-development-payment-choice required :selected="$subscription->development_payment_mode" />
                        @if($canAdjustPrice)
                            <label class="form-field">
                                <span class="form-field__label">{{ __('Nouveau prix convenu (USD)') }}</span>
                                <input name="new_price" type="number" min="0.01" max="9999999999.99" step="0.01" class="form-control" value="{{ old('new_price') }}">
                                <small class="text-body-secondary">{{ __('Laissez vide pour conserver le prix actuel ou appliquer celui de la nouvelle formule.') }}</small>
                                @error('new_price')<span class="form-field__error">{{ $message }}</span>@enderror
                            </label>
                        @endif
                        <div class="form-plan-summary form-grid__wide" aria-live="polite">
                            <strong>{{ __('Aperçu des montants') }}</strong>
                            <span>{{ __('Total') }} : <span data-reservation-total>{{ number_format((float) $subscription->contract_total, 2, ',', ' ') }} USD</span></span>
                            <span>{{ __('Mensualité') }} : <span data-reservation-monthly>—</span></span>
                            <span>{{ __('Dernière mensualité') }} : <span data-reservation-final>—</span></span>
                        </div>
                        <label class="form-field form-grid__wide">
                            <span class="form-field__label">{{ __('Motif de la modification') }}</span>
                            <textarea name="reason" class="form-control" rows="3" maxlength="1000" required>{{ old('reason') }}</textarea>
                            @error('reason')<span class="form-field__error" role="alert">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </div>
            </section>
            <div class="form-actions">
                <a class="btn btn-outline-secondary" href="{{ route('subscriptions.show', $subscription) }}">{{ __('Annuler') }}</a>
                <button type="submit" class="btn btn-app-primary resource-button">{{ __('Enregistrer la réservation') }}</button>
            </div>
        </form>
    </div>
</x-layouts.app>
