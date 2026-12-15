<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('renders a branded error without exposing the exception message', function (int $code, string $translation) {
    config(['app.debug' => false]);
    Route::get('/error-page-test', fn () => abort($code, 'Internal details must stay private.'));

    $this->get('/error-page-test')->assertStatus($code)
        ->assertSee('Cité Étoile du Monde')
        ->assertSee(__('errors.'.$translation.'.title'))
        ->assertDontSee('Internal details must stay private.');
})->with([
    [403, '403'], [404, '404'], [419, '419'], [429, '429'], [500, '500'], [503, '503'], [418, '4xx'],
]);

it('keeps JSON responses for API errors', function () {
    config(['app.debug' => false]);

    $this->getJson('/api/error-page-test')->assertNotFound()->assertJsonStructure(['message']);
});

it('links authenticated customers back to their portal from error pages', function (int $code, string $path) {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/portal/error-page-test', fn () => abort($code));
    $user = User::factory()->create();
    $this->seed(RoleSeeder::class);
    $user->roles()->attach(Role::query()->where('name', 'customer')->firstOrFail());

    $this->actingAs($user)->get($path)->assertStatus($code)
        ->assertSee('href="'.route('portal.dashboard').'"', false)
        ->assertSee(__('errors.portal'));
})->with([
    [403, '/portal/error-page-test'],
    [404, '/portal/missing-page-test'],
    [500, '/portal/error-page-test'],
]);
