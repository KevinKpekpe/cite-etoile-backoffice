<?php

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->seed([RoleSeeder::class, PermissionSeeder::class, SettingSeeder::class]);
});

it('allows only the superadmin to upload an application logo and audits the change', function () {
    $user = User::factory()->create();
    $user->roles()->attach(Role::query()->where('name', 'super_admin')->firstOrFail());
    $this->actingAs($user)->post(route('settings.logo.update'), ['logo' => UploadedFile::fake()->image('logo.png', 900, 300)])
        ->assertRedirect()->assertSessionHasNoErrors();
    $path = Setting::query()->where('setting_group', 'company')->where('setting_key', 'logo')->value('value');
    Storage::disk('public')->assertExists($path);
    $this->get(route('branding.logo'))->assertOk()->assertHeader('content-type', 'image/png');
    $this->assertDatabaseHas('audit_logs', ['action' => 'setting.updated', 'user_id' => $user->id]);
});

it('rejects logo replacement by ordinary administrators', function () {
    $user = User::factory()->create();
    $user->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail());
    $this->actingAs($user)->get(route('settings.index'))->assertOk()->assertDontSee('id="application-logo"', false);
    $this->post(route('settings.logo.update'), ['logo' => UploadedFile::fake()->image('logo.png')])->assertForbidden();
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

it('rejects unsafe and oversized files', function () {
    $user = User::factory()->create();
    $user->roles()->attach(Role::query()->where('name', 'super_admin')->firstOrFail());
    foreach ([UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'), UploadedFile::fake()->image('large.png')->size(2049)] as $file) {
        $this->actingAs($user)->post(route('settings.logo.update'), ['logo' => $file])->assertSessionHasErrors('logo');
    }
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

it('serves the default logo and redirects guests attempting replacement', function () {
    $this->get(route('branding.logo'))->assertOk()->assertHeader('content-type', 'image/png');
    $this->post(route('settings.logo.update'))->assertRedirect(route('login'));
});
