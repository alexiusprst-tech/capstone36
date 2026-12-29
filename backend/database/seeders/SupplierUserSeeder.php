<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SupplierUserSeeder extends Seeder
{
    /**
     * Seed user accounts for all registered suppliers with password "password".
     */
    public function run(): void
    {
        $supplierAccounts = [
            [
                'email' => 'supplier@alpharo.co.id',
                'name' => 'PT Synnex Metrodata Indonesia (Akun Demo Supplier)',
                'supplier_id' => 1,
                'password' => Hash::make('password123'),
            ],
            [
                'email' => 'supplier1@alpharo.co.id',
                'name' => 'Hendra Gunawan (PT Synnex Metrodata Indonesia)',
                'supplier_id' => 1,
                'password' => Hash::make('password123'),
            ],
            [
                'email' => 'supplier2@alpharo.co.id',
                'name' => 'Budi Setiawan (CV Sumber Makmur Komputer)',
                'supplier_id' => 2,
                'password' => Hash::make('password123'),
            ],
            [
                'email' => 'supplier3@alpharo.co.id',
                'name' => 'Siti Nurhaliza (PT Indo Komputer Perkasa)',
                'supplier_id' => 3,
                'password' => Hash::make('password123'),
            ],
            [
                'email' => 'supplier4@alpharo.co.id',
                'name' => 'Ahmad Fauzi (CV Mandiri Perkasa Prima)',
                'supplier_id' => 4,
                'password' => Hash::make('password123'),
            ],
            [
                'email' => 'supplier5@alpharo.co.id',
                'name' => 'Dewi Sartika (PT Cipta Karya Niaga)',
                'supplier_id' => 5,
                'password' => Hash::make('password123'),
            ],
            [
                'email' => 'supplier6@alpharo.co.id',
                'name' => 'Rian Hidayat (PT Global Sarana Solusindo)',
                'supplier_id' => 6,
                'password' => Hash::make('password123'),
            ],
            [
                'email' => 'supplier7@alpharo.co.id',
                'name' => 'Eko Prasetyo (CV Graha Pratama Furniture)',
                'supplier_id' => 7,
                'password' => Hash::make('password123'),
            ],
            [
                'email' => 'supplier8@alpharo.co.id',
                'name' => 'Ir. Bambang Tri (PT Mitra Sejahtera Teknik)',
                'supplier_id' => 8,
                'password' => Hash::make('password123'),
            ],
        ];

        foreach ($supplierAccounts as $acc) {
            User::updateOrCreate(
                ['email' => $acc['email']],
                [
                    'name' => $acc['name'],
                    'password' => $acc['password'],
                    'role' => 'SUPPLIER',
                    'supplier_id' => $acc['supplier_id'],
                ]
            );
        }

        $this->command->info('Supplier user accounts successfully seeded with password: password');
    }
}
