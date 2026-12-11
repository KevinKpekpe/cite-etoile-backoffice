<?php

namespace Database\Seeders;

use App\Models\PaymentPlan;
use Illuminate\Database\Seeder;

class PaymentPlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [

            // ==========================================
            // ACHAT DE PARCELLE
            // ==========================================

            [
                'code' => 'CASH',
                'name' => 'Formule Cash',
                'total_price' => '2500.00',
                'monthly_amount' => null,
                'duration_months' => 0,
                'frequency' => 'once',
                'active' => true,
                'includes_construction' => false,
            ],
            [
                'code' => 'CREDIT_1Y',
                'name' => 'Crédit 1 an',
                'total_price' => '3600.00',
                'monthly_amount' => '300.00',
                'duration_months' => 12,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => false,
            ],
            [
                'code' => 'CREDIT_3Y',
                'name' => 'Crédit 3 ans',
                'total_price' => '6200.00',
                'monthly_amount' => '175.00',
                'duration_months' => 36,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => false,
            ],
            [
                'code' => 'CREDIT_5Y',
                'name' => 'Crédit 5 ans',
                'total_price' => '7500.00',
                'monthly_amount' => '125.00',
                'duration_months' => 60,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => false,
            ],
            [
                'code' => 'CREDIT_10Y',
                'name' => 'Crédit 10 ans',
                'total_price' => '9000.00',
                'monthly_amount' => '75.00',
                'duration_months' => 120,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => false,
            ],

            // ==========================================
            // ACHAT + CONSTRUCTION
            // ==========================================

            [
                'code' => 'CONSTRUCTION_10Y_C',
                'name' => 'Achat + Construction 10 ans (C)',
                'total_price' => '21000.00',
                'monthly_amount' => '175.00',
                'duration_months' => 120,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => true,
            ],
            [
                'code' => 'CONSTRUCTION_10Y_B',
                'name' => 'Achat + Construction 10 ans (B)',
                'total_price' => '24000.00',
                'monthly_amount' => '200.00',
                'duration_months' => 120,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => true,
            ],
            [
                'code' => 'CONSTRUCTION_10Y_A',
                'name' => 'Achat + Construction 10 ans (A)',
                'total_price' => '27000.00',
                'monthly_amount' => '225.00',
                'duration_months' => 120,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => true,
            ],
            [
                'code' => 'CONSTRUCTION_15Y_C',
                'name' => 'Achat + Construction 15 ans (C)',
                'total_price' => '25200.00',
                'monthly_amount' => '140.00',
                'duration_months' => 180,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => true,
            ],
            [
                'code' => 'CONSTRUCTION_20Y_C',
                'name' => 'Achat + Construction 20 ans (C)',
                'total_price' => '30000.00',
                'monthly_amount' => '125.00',
                'duration_months' => 240,
                'frequency' => 'monthly',
                'active' => true,
                'includes_construction' => true,
            ],
        ];

        foreach ($plans as $plan) {
            $record = PaymentPlan::withTrashed()->firstOrCreate(
                ['code' => $plan['code']],
                $plan,
            );

            if ($plan['includes_construction'] && ! $record->includes_construction) {
                $record->update(['includes_construction' => true]);
            }
        }
    }
}
