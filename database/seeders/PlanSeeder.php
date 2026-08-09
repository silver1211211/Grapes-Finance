<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Wine Press',
                'slug' => 'wine-press',
                'min_amount' => 1,
                'max_amount' => 300,
                'duration_hours' => 12,
                'return_percent' => 135.00,
                'daily_display_percent' => 270.00,
                'payment_schedule_text' => 'Receive 135.00% every 12 hours',
                'status' => 'active',
            ],
            [
                'name' => 'Soda Press',
                'slug' => 'soda-press',
                'min_amount' => 300,
                'max_amount' => 800,
                'duration_hours' => 6,
                'return_percent' => 135.00,
                'daily_display_percent' => 540.00,
                'payment_schedule_text' => 'Receive 135.00% every 6 hours',
                'status' => 'active',
            ],
            [
                'name' => 'Seigniorage Yields',
                'slug' => 'seigniorage-yields',
                'min_amount' => 800,
                'max_amount' => 2000,
                'duration_hours' => 3,
                'return_percent' => 135.00,
                'daily_display_percent' => 1080.00,
                'payment_schedule_text' => 'Receive 135.00% every 3 hours',
                'status' => 'active',
            ],
            [
                'name' => 'X-Grapes Farm',
                'slug' => 'x-grapes-farm',
                'min_amount' => 2000,
                'max_amount' => null,
                'duration_hours' => 1,
                'return_percent' => 135.00,
                'daily_display_percent' => 3240.00,
                'payment_schedule_text' => 'Receive 135.00% every 1 hour',
                'status' => 'active',
            ],
        ];

        foreach ($plans as $plan) {
            Plan::firstOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
