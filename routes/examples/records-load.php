<?php

declare(strict_types=1);

use App\Integration\Orders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// #region sjs:records-load.server
// GET /api/orders — every order, in key order. The list pages, sorts and filters them in the browser
Route::get('/api/orders', function () {
    return DB::table('orders')->orderBy('id')->get()->map(Orders::record(...));   // priority: 0/1 → false/true
});
// #endregion
