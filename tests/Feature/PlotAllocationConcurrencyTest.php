<?php

use App\Models\Customer;
use App\Models\PaymentPlan;
use App\Models\Plot;
use App\Models\Subscription;
use App\Services\SubscriptionAllocation;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(DatabaseMigrations::class);

test('concurrent allocation waits for the first transaction and translates only the plot collision', function () {
    $plot = Plot::factory()->create(['commercial_status' => 'available']);
    $otherPlot = Plot::factory()->create();
    $attributes = Subscription::factory()->raw([
        'plot_id' => $plot->id,
        'customer_id' => Customer::factory()->create()->id,
        'payment_plan_id' => PaymentPlan::factory()->create()->id,
        'commercial_status' => 'pending',
    ]);
    $competingAttributes = [...$attributes, 'subscription_number' => 'SUB-COMPETING'];
    $allocation = app(SubscriptionAllocation::class);
    $primary = DB::connection();
    config(['database.connections.allocation_competitor' => [...$primary->getConfig(), 'name' => 'allocation_competitor']]);
    $competitor = DB::connection('allocation_competitor');
    $competitor->statement('SET SESSION innodb_lock_wait_timeout = 1');

    $primary->beginTransaction();

    try {
        Plot::query()->lockForUpdate()->findOrFail($plot->id);
        $allocation->create($attributes);

        try {
            DB::usingConnection('allocation_competitor', fn () => $allocation->create($competingAttributes));
            $this->fail('The competing insert should wait for the open transaction.');
        } catch (QueryException $exception) {
            expect((int) $exception->errorInfo[1])->toBe(1205);
        }

        $primary->commit();

        try {
            DB::usingConnection('allocation_competitor', fn () => $allocation->create($competingAttributes));
            $this->fail('The second allocation should fail with a plot validation error.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toHaveKey('plot_id');
        }

        expect(fn () => $allocation->create([...$attributes, 'plot_id' => $otherPlot->id]))
            ->toThrow(UniqueConstraintViolationException::class);
        $this->assertDatabaseCount('subscriptions', 1);
    } finally {
        if ($primary->transactionLevel() > 0) {
            $primary->rollBack();
        }

        DB::purge('allocation_competitor');
    }
});
