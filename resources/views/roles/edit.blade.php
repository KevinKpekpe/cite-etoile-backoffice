<x-layouts.app :title="__('roles.permissions')">
    @php
        $roleName = trans()->has('roles.'.$role->name) ? __('roles.'.$role->name) : $role->name;
        $protected = $role->isProtected();
        $current = $role->permissions->modelKeys();
        $selected = old('permissions_present') ? collect(old('permissions', [])) : collect($current);
    @endphp

    <div class="form-page">
        <header class="resource-heading">
            <div>
                <p class="app-kicker">{{ __('roles.title') }}</p>
                <h1 class="resource-heading__title">{{ $roleName }}</h1>
                <p class="resource-heading__description">{{ __($protected ? 'roles.protected' : 'roles.edit_intro') }}</p>
            </div>
            <a class="btn btn-outline" href="{{ route('roles.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i>{{ __('roles.back') }}</a>
        </header>

        <form action="{{ route('roles.update', $role) }}" method="POST" class="form-page__content">
            @csrf
            @method('PUT')
            <input type="hidden" name="permissions_present" value="1">

            @foreach(['permissions_present', 'permissions', 'permissions.*'] as $field)
                @error($field)<p class="form-field__error" role="alert">{{ $message }}</p>@enderror
            @endforeach

            <section class="form-section" aria-labelledby="role-permissions-title">
                <div class="form-section__header">
                    <h2 id="role-permissions-title">{{ __('roles.permissions') }}</h2>
                </div>
                <div class="form-section__body">
                    <div class="form-grid">
                        @foreach($permissions as $group => $items)
                            <fieldset class="form-field">
                                <legend class="form-field__label">{{ trans()->has('roles.groups.'.$group) ? __('roles.groups.'.$group) : $group }}</legend>
                                @foreach($items as $permission)
                                    @php
                                        $action = str($permission->name)->after('.')->toString();
                                        $locked = $protected || $permission->name === \App\Models\Permission::PORTAL_ACCESS;
                                    @endphp
                                    <label class="form-check">
                                        <input type="checkbox" class="form-check-input" name="permissions[]" value="{{ $permission->id }}"
                                            @checked($locked ? in_array($permission->id, $current, true) : $selected->contains($permission->id))
                                            @disabled($locked)>
                                        <span class="form-check-label">{{ trans()->has('roles.verbs.'.$action) ? __('roles.verbs.'.$action) : $permission->name }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                </div>
            </section>
            @unless($protected)
                <div class="form-actions"><button class="btn btn-primary" type="submit">{{ __('roles.save') }}</button></div>
            @endunless
        </form>
    </div>
</x-layouts.app>
