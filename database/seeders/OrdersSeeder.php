<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The orders of the Work with Records examples, from shared/seed/orders.json. Replaces every order, so the
 * demo's Start over on records-edit runs it too (App\Support\Demo::resetOrders).
 */
class OrdersSeeder extends Seeder
{
    public function run(): void
    {
        $orders = json_decode((string) file_get_contents(base_path('shared/seed/orders.json')), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($orders) {
            DB::table('orders')->delete();
            foreach (array_chunk($orders, 100) as $chunk) {
                DB::table('orders')->insert($chunk);
            }
        });
    }
}
