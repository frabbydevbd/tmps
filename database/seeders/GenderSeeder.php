<?php

namespace Database\Seeders;

use App\Models\Configaration\Gender;
use Illuminate\Database\Seeder;

class GenderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $genders = [
            ['name' => 'Male'],
            ['name' => 'Female'],
            ['name' => 'Undisclosed'],
        ];

        foreach ($genders as $index => $gender) {
            Gender::updateOrCreate(
                ['name' => $gender['name']],
                [
                    'display_order' => $index + 1,
                    'is_active' => true,
                ]
            );
        }
    }
}
