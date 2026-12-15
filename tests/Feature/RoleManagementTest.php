<?php

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
});

it('lists roles and applies changes to the users of an internal role even after reseeding', function () {
    $superAdmin = roleManagementUser('super_admin');
    $cashier = roleManagementUser('cashier');
    $role = $cashier->roles()->sole();
    $permission = Permission::query()->where('name', 'reports.view')->sole();

    $this->actingAs($superAdmin)->get(route('roles.index'))->assertOk()
        ->assertSee(__('roles.cashier'));
    $this->get(route('roles.edit', $role))->assertOk()->assertSee(__('roles.permissions'));
    $this->put(route('roles.update', $role), ['permissions_present' => '1', 'permissions' => [$permission->id]])
        ->assertRedirect(route('roles.edit', $role))->assertSessionHasNoErrors();

    $this->seed(PermissionSeeder::class);

    expect($role->permissions()->pluck('name')->all())->toBe(['reports.view']);
    $audit = AuditLog::query()->where('action', 'role.permissions_updated')->sole();
    expect($audit->user_id)->toBe($superAdmin->id)
        ->and($audit->new_values['permissions'])->toBe(['reports.view']);
    $this->actingAs($cashier)->get(route('reports.index'))->assertOk();
    $this->get(route('payments.index'))->assertForbidden();
});

it('keeps an intentionally empty permission set after reseeding', function () {
    $role = Role::query()->where('name', 'direction')->sole();

    $this->actingAs(roleManagementUser('super_admin'))
        ->put(route('roles.update', $role), ['permissions_present' => '1'])
        ->assertRedirect(route('roles.edit', $role));

    $this->seed(PermissionSeeder::class);

    expect($role->permissions()->count())->toBe(0);
});

it('protects system roles from permission changes', function (string $name) {
    $role = Role::query()->where('name', $name)->sole();

    $this->actingAs(roleManagementUser('super_admin'))
        ->get(route('roles.edit', $role))->assertOk()->assertSee(__('roles.protected'));
    $this->put(route('roles.update', $role), ['permissions_present' => '1'])->assertForbidden();
})->with(['super_admin', 'customer']);

it('restricts role management to super administrators', function () {
    $role = Role::query()->where('name', 'commercial')->sole();

    $this->get(route('roles.index'))->assertRedirect(route('login'));
    $this->actingAs(roleManagementUser('admin'))->get(route('roles.index'))->assertForbidden();
    $this->get(route('roles.edit', $role))->assertForbidden();
    $this->put(route('roles.update', $role), ['permissions_present' => '1'])->assertForbidden();
});

it('rejects invalid permission selections', function () {
    $role = Role::query()->where('name', 'cashier')->sole();
    $portalPermission = Permission::query()->where('name', 'portal.view')->sole();
    $before = $role->permissions()->pluck('name')->sort()->values()->all();

    $this->actingAs(roleManagementUser('super_admin'))->from(route('roles.edit', $role))
        ->put(route('roles.update', $role), ['permissions_present' => '1', 'permissions' => [$portalPermission->id, 0]])
        ->assertRedirect(route('roles.edit', $role))->assertSessionHasErrors(['permissions.0', 'permissions.1']);

    expect($role->permissions()->pluck('name')->sort()->values()->all())->toBe($before);
});

function roleManagementUser(string $name): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::query()->where('name', $name)->sole());

    return $user;
}
