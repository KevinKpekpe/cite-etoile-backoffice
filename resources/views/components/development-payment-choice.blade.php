@props(['required' => false, 'selected' => 'monthly'])

<label class="form-field">
    <span class="form-field__label">{{ __('Paiement de l’aménagement') }}</span>
    <select name="development_payment_mode" class="form-select" @required($required)>
        <option value="monthly" data-label="{{ __('Mensualités sur 36 mois') }}" @selected(old('development_payment_mode', $selected) === 'monthly')>{{ __('Mensualités sur 36 mois') }}</option>
        <option value="total" data-label="{{ __('Montant total') }}" @selected(old('development_payment_mode', $selected) === 'total')>{{ __('Montant total') }}</option>
    </select>
    <small class="text-body-secondary">{{ __('Première échéance un mois après la signature du contrat.') }}</small>
    <small class="text-body-secondary" data-development-missing hidden>{{ __('Tarif d’aménagement non configuré pour cette formule.') }}</small>
    @error('development_payment_mode')<span class="form-field__error">{{ $message }}</span>@enderror
</label>
