<?php

namespace Database\Seeders;

use App\Actions\Orders\CreatePurchaseOrder;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeder DEMO untuk SQLite lokal saja: diblokir untuk MySQL/MariaDB (App\Support\SchemaGuard)
 * dan menolak berjalan di production. Data mengikuti formulir kertas Doc/DokumenOrder.jpg.
 *
 * Akun demo (kata sandi: "password"):
 *   ADMIN (Admin), MPC (MPC), DIAN / JEJE / YANA / SIMON / THEO (Sales), GUDANG (tanpa akses).
 */
class DatabaseSeeder extends Seeder
{
    public function run(CreatePurchaseOrder $create): void
    {
        if (app()->isProduction()) {
            $this->command->error('Seeder demo tidak boleh dijalankan di production. Gunakan `php artisan salespo:create-user`.');

            return;
        }

        foreach ([
            [1, 'SalesPO', 'A'],
            [2, 'SalesPO', 'M'],
            [3, 'SalesPO', 'S'],
            [4, 'Gudang', 'X'],
        ] as [$id, $module, $type]) {
            Permission::query()->updateOrCreate(['ID' => $id], ['Module' => $module, 'Type' => $type]);
        }

        foreach ([
            [1, 'ADMIN', 1],
            [2, 'MPC', 2],
            [101, 'DIAN', 3],
            [102, 'JEJE', 3],
            [103, 'YANA', 3],
            [104, 'SIMON', 3],
            [105, 'THEO', 3],
            [200, 'GUDANG', 4],
        ] as [$id, $sw, $permission]) {
            User::query()->updateOrCreate(['ID' => $id], ['SW' => $sw, 'Password' => 'password', 'Permission' => $permission]);
        }

        $customers = [
            101 => ['BMJ', 'BMS', 'BMG', 'SAJ', 'SAB', 'SAS', 'ARJ', 'IC', 'WRJ'],
            102 => ['MRK', 'ANK', 'LLL', 'SBY', 'MELATI'],
            103 => ['HK', 'RIZAL', 'DEPAUL', 'JOYO', 'MUG', 'PANTES'],
        ];
        $customerId = 1000;

        foreach ($customers as $salesman => $names) {
            foreach ($names as $name) {
                $customerId++;
                Customer::query()->updateOrCreate(['ID' => $customerId], ['Description' => $name, 'Salesman' => $salesman]);
            }
        }

        foreach ([
            [5001, 104, 17, 'GRKT - 10417 (P175)', 'Y', 14],
            [5002, 22, 1, 'CNTG - 2201', 'Y', 12],
            [5003, 31, 5, 'GLG - 3105 (P160)', 'Y', 9],
            [5004, 31, 6, 'GLG - 3106', 'N', 9],
        ] as [$id, $model, $serialNo, $description, $active, $platform]) {
            Product::query()->updateOrCreate(['ID' => $id], [
                'Model' => $model,
                'SerialNo' => $serialNo,
                'Description' => $description,
                'UploadDate' => today()->subMonths(2)->toDateString(),
                'Active' => $active,
                'Platform' => $platform,
            ]);
        }

        // Contoh PO seperti tulisan tangan di formulir: BMJ 6K = 5, 8K = 5.
        $create->handle(User::query()->findOrFail(101), [
            'client_key' => (string) Str::uuid(),
            'product_id' => 5001,
            'lines' => [
                ['customer_id' => 1001, 'qty' => [6 => 5, 8 => 5]],
                ['customer_id' => 1002, 'qty' => [16 => 2]],
                ['customer_id' => 0, 'qty' => [8 => 3]],
            ],
        ]);

        $create->handle(User::query()->findOrFail(2), [
            'client_key' => (string) Str::uuid(),
            'salesman_id' => 102,
            'product_id' => 5001,
            'lines' => [
                ['customer_id' => 1010, 'qty' => [17 => 4, 6 => 2]],
            ],
        ]);

        $create->handle(User::query()->findOrFail(103), [
            'client_key' => (string) Str::uuid(),
            'product_id' => 5002,
            'lines' => [
                ['customer_id' => 1015, 'qty' => [8 => 2, 16 => 1]],
            ],
        ]);

        $this->command->info('Akun demo: ADMIN / MPC / DIAN / JEJE / YANA / SIMON / THEO — kata sandi "password" (GUDANG = tanpa akses).');
    }
}
