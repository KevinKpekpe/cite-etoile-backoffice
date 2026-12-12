<x-layouts.app title="{{ __('portal.my_profile') }}">
    <div class="form-page portal-page">
        <header class="resource-heading">
            <div>
                <p class="app-kicker">{{ __('portal.customer_area') }}</p>
                <h1 class="resource-heading__title">{{ __('portal.personal_information') }}</h1>
                <p class="resource-heading__description">{{ __('portal.profile_description') }}</p>
            </div>
        </header>

        @cannot('portal.profile.update')
            <p role="status">{{ __('portal.profile_edit_disabled') }}</p>
        @endcannot
        <fieldset @disabled(! auth()->user()->can('portal.profile.update'))>
        <form method="POST" action="{{ route('portal.profile.update') }}" enctype="multipart/form-data" class="form-page__content">
            @csrf
            @method('PUT')
            <section class="form-section">
                <div class="form-section__header"><span class="form-section__number">01</span><div><h2>{{ __('portal.profile_photo') }}</h2><p>{{ __('portal.add_profile_photo') }}</p></div></div>
                <div class="form-section__body">
                    <div class="d-flex align-items-center gap-4">
                        <div class="profile-avatar-preview">
                            @if($customer->avatar_path)
                                <img src="{{ Storage::url($customer->avatar_path) }}" alt="{{ $customer->first_name }}" class="rounded-circle object-cover" style="width: 80px; height: 80px;">
                            @else
                                <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center fw-bold fs-4" style="width: 80px; height: 80px;">
                                    {{ mb_strtoupper(mb_substr($customer->first_name, 0, 1).mb_substr($customer->last_name, 0, 1)) }}
                                </div>
                            @endif
                        </div>
                        <div>
                            <label class="form-label mb-1">{{ __('portal.choose_new_photo') }}</label>
                            <input type="file" name="avatar" accept="image/png,image/jpeg,image/jpg,image/webp" class="form-control mb-2 @error('avatar') is-invalid @enderror">
                            @error('avatar')<span class="form-field__error d-block mb-2">{{ $message }}</span>@enderror
                            @if($customer->avatar_path)
                                <label class="form-check-label text-danger small cursor-pointer">
                                    <input type="checkbox" name="remove_avatar" value="1" class="form-check-input me-1"> {{ __("Supprimer la photo actuelle") }}
                                </label>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            <section class="form-section">
                <div class="form-section__header"><span class="form-section__number">02</span><div><h2>{{ __('portal.identity_contact') }}</h2><p>{{ __('portal.contact_details_description') }}</p></div></div>
                <div class="form-section__body">
                    <p class="small text-body-secondary mb-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ __('portal.identity_change_requires_staff') }}</p>
                    <div class="form-grid form-grid--three" data-customer-form data-autocomplete-copy="{{ json_encode(['city' => __('Saisie assistée des villes'), 'commune' => __('Saisie assistée des communes'), 'address' => __('Saisie assistée d’adresse')], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                    <label class="form-field">
                        <span class="form-field__label">{{ __('auth.username') }}</span>
                        <input name="username" value="{{ old('username', auth()->user()->username) }}" class="form-control @error('username') is-invalid @enderror" autocomplete="username" maxlength="40" autocapitalize="none">
                        @error('username')<span class="form-field__error">{{ $message }}</span>@enderror
                    </label>
                    @foreach(['first_name' => 'Prénom', 'last_name' => 'Nom', 'middle_name' => 'Postnom', 'phone' => 'Téléphone principal', 'secondary_phone' => 'Téléphone secondaire', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail', 'commune' => 'Commune', 'city' => 'Ville', 'country' => 'Pays', 'nationality' => 'Nationalité'] as $field => $label)
                        <label class="form-field">
                            <span class="form-field__label">{{ $label }}@if(in_array($field, ['first_name', 'last_name', 'phone']))<span class="form-required">*</span>@endif</span>
                            <input @readonly(in_array($field, ['first_name', 'last_name', 'middle_name', 'nationality'])) id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $customer->{$field}) }}" class="form-control @error($field) is-invalid @enderror" @required(in_array($field, ['first_name', 'last_name', 'phone']))>
                            @error($field)<span class="form-field__error">{{ $message }}</span>@enderror
                        </label>
                    @endforeach
                    <label class="form-field form-grid__wide"><span class="form-field__label">{{ __('portal.address') }}</span><textarea name="address" id="address" rows="3" class="form-control @error('address') is-invalid @enderror">{{ old('address', $customer->address) }}</textarea>@error('address')<span class="form-field__error">{{ $message }}</span>@enderror</label>
                </div></div>
            </section>
            <div class="form-actions"><button class="btn btn-primary" type="submit">{{ __('portal.save_changes') }}</button></div>
        </form>
        </fieldset>

        <section class="form-section">
            <div class="form-section__header"><span class="form-section__number">03</span><div><h2>{{ __('identity_changes.title') }}</h2><p>{{ __('identity_changes.description') }}</p></div></div>
            <div class="form-section__body">
                @can('portal.profile.update')
                    <form method="POST" action="{{ route('portal.identity-changes.store') }}" class="form-page__content mb-4">
                        @csrf
                        <div class="form-grid">
                        @foreach(['first_name', 'last_name', 'middle_name', 'nationality'] as $field)
                            <label class="form-field">
                                <span class="form-field__label">{{ __('identity_changes.'.$field) }}@if(in_array($field, ['first_name', 'last_name']))<span class="form-required">*</span>@endif</span>
                                <input class="form-control" name="{{ $field }}" value="{{ old($field, $customer->{$field}) }}" maxlength="100" @required(in_array($field, ['first_name', 'last_name']))>
                                @error($field)<span class="form-field__error">{{ $message }}</span>@enderror
                            </label>
                        @endforeach
                        <label class="form-field form-grid__wide"><span class="form-field__label">{{ __('identity_changes.reason') }}<span class="form-required">*</span></span><textarea class="form-control" name="reason" rows="3" required maxlength="2000">{{ old('reason') }}</textarea></label>
                        </div>
                        @error('reason')<p class="form-field__error">{{ $message }}</p>@enderror
                        <div class="form-actions"><button type="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>{{ __('identity_changes.submit') }}</button></div>
                    </form>
                @endcan
                @include('customers.identity-changes', ['canReview' => false])
            </div>
        </section>

        <section class="form-section profile-security-section">
            <div class="form-section__header"><span class="form-section__number">04</span><div><h2>{{ __('portal.password') }}</h2><p>{{ __('portal.choose_password') }}</p></div></div>
            <div class="form-section__body">
                <form method="POST" action="{{ route('portal.profile.password.update') }}" class="form-page__content">
                    @csrf
                    @method('PUT')
                    <div class="form-grid">
                        <x-auth-input name="current_password" label="Mot de passe actuel" type="password" autocomplete="current-password" required />
                        <p class="form-grid__wide profile-password-note">{{ __('portal.password_change_note') }}</p>
                        <x-auth-input name="password" label="Nouveau mot de passe" type="password" autocomplete="new-password" required />
                        <x-auth-input name="password_confirmation" label="Confirmer le nouveau mot de passe" type="password" autocomplete="new-password" required />
                    </div>
                    <div class="form-actions"><button class="btn btn-primary" type="submit">{{ __('portal.update_password') }}</button></div>
                </form>
            </div>
        </section>
    </div>
</x-layouts.app>
