<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['seed.superadmin.password' => 'Strong-super-secret-123!', 'seed.admin.password' => 'Strong-admin-secret-456!']);
});

test('parcel plan places each numbered plot on the avenue of its block', function () {
    $this->app->make(DatabaseSeeder::class)->run();

    $this->assertDatabaseHas('neighborhoods', ['code' => 'Q-BLOC-1', 'name' => 'Grand Bloc 1']);
    $this->assertDatabaseHas('neighborhoods', ['code' => 'Q-BLOC-2', 'name' => 'Grand Bloc 2']);

    expect(plotLocation('PLT-0001'))->toBe(['1', 'AV-ETO', 'Q-BLOC-1'])
        ->and(plotLocation('PLT-0132'))->toBe(['132', 'AV-NEP', 'Q-BLOC-1'])
        ->and(plotLocation('PLT-0133'))->toBe(['133', 'AV-ETO', 'Q-BLOC-2'])
        ->and(plotLocation('PLT-0264'))->toBe(['264', 'AV-NEP', 'Q-BLOC-2']);

    $this->assertDatabaseHas('avenues', ['code' => 'AV-SOL', 'name' => 'Avenue Soleil']);
    $this->assertDatabaseHas('avenues', ['code' => 'AV-LUM', 'name' => 'Avenue Lumière']);
    $this->assertDatabaseHas('avenues', ['code' => 'AV-URA', 'name' => 'Avenue Uranus']);
    $this->assertDatabaseHas('avenues', ['code' => 'AV-NEP', 'name' => 'Avenue Neptune']);
    $this->assertDatabaseHas('payment_plans', ['code' => 'CASH', 'includes_construction' => false]);
    $this->assertDatabaseHas('payment_plans', ['code' => 'CONSTRUCTION_10Y_C', 'includes_construction' => true]);

    $boundaryIds = DB::table('avenues')->whereIn('code', ['AV-SOL', 'AV-LUM', 'AV-URA'])->pluck('id');
    expect(DB::table('plots')->whereIn('avenue_id', $boundaryIds)->count())->toBe(0)
        ->and(DB::table('payment_plans')->where('includes_construction', true)->count())->toBe(5);
});

/**
 * @return array{0: string, 1: string, 2: string}
 */
function plotLocation(string $reference): array
{
    $plot = DB::table('plots')->where('reference', $reference)->first();
    $avenue = DB::table('avenues')->where('id', $plot->avenue_id)->first();
    $neighborhood = DB::table('neighborhoods')->where('id', $avenue->neighborhood_id)->first();

    return [$plot->plot_number, $avenue->code, $neighborhood->code];
}

test('production seed initializes reference data without demo transactions', function () {
    $this->app->instance('env', 'production');
    $this->app->make(DatabaseSeeder::class)->run();
    $this->app->make(DatabaseSeeder::class)->run();

    expect(DB::table('roles')->count())->toBe(7)
        ->and(DB::table('users')->count())->toBe(2)
        ->and(DB::table('users')->orderBy('email')->pluck('email')->all())->toBe([
            'admin@cite-etoile.cd',
            'superadmin@cite-etoile.cd',
        ])
        ->and(DB::table('payment_plans')->count())->toBe(10)
        ->and(DB::table('neighborhoods')->count())->toBe(2)
        ->and(DB::table('avenues')->count())->toBe(15)
        ->and(DB::table('plots')->count())->toBe(264)
        ->and(DB::table('customers')->count())->toBe(0)
        ->and(DB::table('subscriptions')->count())->toBe(0)
        ->and(DB::table('settings')->count())->toBeGreaterThan(0);
});

test('reseeding preserves configured values and works without bootstrap passwords', function () {
    $this->app->make(DatabaseSeeder::class)->run();
    $admin = User::where('email', 'admin@cite-etoile.cd')->firstOrFail();
    $admin->update(['password' => 'My-new-admin-password!', 'first_name' => 'Changed']);
    DB::table('payment_plans')->where('code', 'CASH')->update(['total_price' => '12345.00']);
    DB::table('settings')->where('setting_group', 'company')->where('setting_key', 'name')->update(['value' => 'My Company']);
    DB::table('avenues')->where('code', 'AV-SOL')->update(['name' => 'My Avenue']);
    DB::table('neighborhoods')->where('code', 'Q-BLOC-1')->update(['name' => 'My Neighborhood']);
    config(['seed.superadmin.password' => null, 'seed.admin.password' => null]);
    $this->app->instance('env', 'production');
    $this->app->make(DatabaseSeeder::class)->run();

    expect(Hash::check('My-new-admin-password!', $admin->fresh()->password))->toBeTrue();
    expect($admin->fresh()->first_name)->toBe('Changed');
    $this->assertDatabaseHas('settings', ['setting_group' => 'company', 'setting_key' => 'name', 'value' => 'My Company']);
    $this->assertDatabaseHas('payment_plans', ['code' => 'CASH', 'total_price' => '12345.00']);
    $this->assertDatabaseHas('avenues', ['code' => 'AV-SOL', 'name' => 'My Avenue']);
    $this->assertDatabaseHas('neighborhoods', ['code' => 'Q-BLOC-1', 'name' => 'My Neighborhood']);
});

test('missing administrator password prevents partial account creation in production', function () {
    $this->app->instance('env', 'production');
    config(['seed.admin.password' => null]);
    expect(fn () => $this->app->make(DatabaseSeeder::class)->run())->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('users', 0);
});

test('administrator addresses must be valid and distinct', function (string $email) {
    config(['seed.admin.email' => $email]);
    expect(fn () => $this->app->make(DatabaseSeeder::class)->run())->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('users', 0);
})->with(['invalid', 'SUPERADMIN@cite-etoile.cd']);

test('bootstrap does not promote an existing unrelated account', function () {
    $user = User::factory()->create(['email' => 'admin@cite-etoile.cd']);
    expect(fn () => $this->app->make(DatabaseSeeder::class)->run())->toThrow(RuntimeException::class);
    expect($user->roles()->count())->toBe(0);
    $this->assertDatabaseCount('users', 1);
});

function initialSettingsPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'company' => ['name' => 'MJIC Test', 'logo' => 'https://example.test/logo.png', 'phone' => '+243000000000', 'email' => 'contact@example.test', 'address' => 'Kinshasa'],
        'project' => ['name' => 'Étoile Test'],
        'finance' => ['currency' => 'CDF', 'payment_methods' => ['cash', 'mobile_money']],
        'customer' => ['prefix' => 'CUS'], 'payment' => ['prefix' => 'PMT'], 'receipt' => ['prefix' => 'RCP'], 'contract' => ['prefix' => 'CNT'],
        'subscription' => ['allow_partial_payment' => true, 'allow_advance_payment' => false],
        'platform' => ['locale' => 'fr'],
        'portal' => [
            'site_title' => 'Espace Client Test',
            'welcome_message' => 'Bienvenue.',
            'support_email' => 'support@test.cd',
            'support_phone' => '+243000000001',
            'allow_profile_edit' => true,
            'show_payment_history' => true,
        ],
    ], $overrides);
}

test('settings can be saved after a fresh production seed', function () {
    $this->app->make(DatabaseSeeder::class)->run();
    $admin = User::where('email', 'admin@cite-etoile.cd')->firstOrFail();
    $admin->update(['must_change_password' => false]);
    $this->actingAs($admin)->put(route('settings.update'), initialSettingsPayload())
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseHas('settings', ['setting_group' => 'company', 'setting_key' => 'name', 'value' => 'MJIC Test']);
});
