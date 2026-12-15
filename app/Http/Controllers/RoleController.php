<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::query()->withCount(['permissions', 'users'])->orderBy('name')->get();

        return view('roles.index', compact('roles'));
    }

    public function edit(Role $role): View
    {
        $role->load('permissions');
        $permissions = Permission::query()->orderBy('name')->get()
            ->groupBy(fn (Permission $permission): string => str($permission->name)->before('.')->toString());

        return view('roles.edit', compact('role', 'permissions'));
    }

    public function update(Request $request, Role $role, AuditService $audit): RedirectResponse
    {
        abort_if($role->isProtected(), 403);

        $request->validate([
            'permissions_present' => ['accepted'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['required', 'integer', 'distinct', Rule::exists('permissions', 'id')->whereNot('name', Permission::PORTAL_ACCESS)],
        ]);
        $selectedIds = array_map(intval(...), $request->array('permissions'));

        DB::transaction(function () use ($role, $selectedIds, $request, $audit): void {
            $role = Role::query()->lockForUpdate()->findOrFail($role->getKey());
            abort_if($role->isProtected(), 403);

            $before = $role->permissions()->pluck('permissions.name', 'permissions.id');
            $permissionIds = $before->filter(fn (string $name): bool => $name === Permission::PORTAL_ACCESS)->keys()
                ->merge($selectedIds);

            $changes = $role->permissions()->sync($permissionIds);
            if ($changes['attached'] === [] && $changes['detached'] === []) {
                return;
            }

            $role->permissions_customized = true;
            $role->save();

            $audit->record($request->user(), 'role.permissions_updated', $role,
                ['permissions' => $before->values()->sort()->values()->all()],
                ['permissions' => $role->permissions()->orderBy('name')->pluck('name')->all()],
                $request,
            );
        });

        return redirect()->route('roles.edit', $role)->with('status', __('roles.updated'));
    }
}
