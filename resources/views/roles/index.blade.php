<x-layouts.app :title="__('roles.title')">
    <div class="resource-page">
        <header class="resource-heading">
            <div>
                <h1 class="resource-heading__title">{{ __('roles.title') }}</h1>
                <p class="resource-heading__description">{{ __('roles.intro') }}</p>
            </div>
        </header>

        <section class="resource-table">
            <div class="table-responsive">
                <table class="table resource-data-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('roles.role') }}</th>
                            <th scope="col">{{ __('roles.users') }}</th>
                            <th scope="col">{{ __('roles.permissions') }}</th>
                            <th scope="col" class="text-end">{{ __('roles.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($roles as $role)
                            <tr>
                                <td>
                                    <strong>{{ trans()->has('roles.'.$role->name) ? __('roles.'.$role->name) : $role->name }}</strong>
                                    @if($role->description)<div class="resource-data-table__secondary">{{ trans()->has('role_descriptions.'.$role->name) ? __('role_descriptions.'.$role->name) : $role->description }}</div>@endif
                                </td>
                                <td>{{ $role->users_count }}</td>
                                <td>{{ $role->permissions_count }}</td>
                                <td class="text-end">
                                    <a class="btn btn-outline btn-sm" href="{{ route('roles.edit', $role) }}">
                                        {{ __($role->isProtected() ? 'roles.view' : 'roles.edit') }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><div class="resource-empty">{{ __('roles.empty') }}</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
