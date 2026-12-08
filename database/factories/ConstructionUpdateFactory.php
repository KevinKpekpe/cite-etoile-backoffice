<?php

namespace Database\Factories;

use App\Models\ConstructionUpdate;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConstructionUpdate> */
class ConstructionUpdateFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['subscription_id' => Subscription::factory()->state(['includes_construction' => true]), 'title' => 'Fondations terminées', 'description' => 'Travaux réalisés.', 'work_date' => now()->toDateString(), 'progress' => 25, 'status' => 'in_progress', 'photos' => []];
    }
}
