<?php

namespace Database\Seeders;

use App\Models\Driver;
use Illuminate\Database\Seeder;

class DriverSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['name' => 'Agus Setiawan', 'phone' => '0812-8811-2201'],
            ['name' => 'Budi Santoso', 'phone' => '0812-8811-2202'],
            ['name' => 'Hendra Wijaya', 'phone' => '0813-8811-2203'],
            ['name' => 'Rudi Hartono', 'phone' => '0813-8811-2204'],
        ];

        foreach ($defaults as $row) {
            Driver::firstOrCreate(
                ['name' => $row['name']],
                [
                    'phone' => $row['phone'],
                    /* */ 'is_active' => true,
                ]
            );
        }
    }
}
