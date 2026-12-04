<?php

declare(strict_types=1);

use App\Integration\Orders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// #region sjs:records-load.server
// Return the full dataset for client-side filtering, sorting, and pagination
Route::get('/api/orders', function () {
    return DB::table('orders')->orderBy('id')->get()->map(Orders::record(...));
});
// #endregion
