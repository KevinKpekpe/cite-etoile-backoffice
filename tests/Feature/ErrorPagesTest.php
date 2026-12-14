<?php

use Illuminate\Support\Facades\Route;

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
