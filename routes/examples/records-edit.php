<?php

declare(strict_types=1);

use App\Integration\Orders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// The list reads with GET /api/orders (routes/examples/records-load.php) and writes one record at a time here.

// #region sjs:records-edit.server
Route::post('/api/orders', function (Request $request) {
    $values = Orders::values($request);
    $order = Orders::insert(['ordered_on' => now()->toDateString(), 'status' => 'new', ...$values]);

    // Return the saved order so that the matrix can use its assigned ID
    return response()->json($order, 201);
});

Route::patch('/api/orders/{id}', function (Request $request, string $id) {
    $values = Orders::values($request, update: true);
    $order = DB::table('orders')->where('id', $id);
    abort_unless($order->exists(), 404, 'Unknown order');
    // Update only the fields sent by the client
    $order->update($values);

    return response()->noContent();
});

Route::delete('/api/orders/{id}', function (string $id) {
    abort_unless(DB::table('orders')->where('id', $id)->delete(), 404, 'Unknown order');

    return response()->noContent();
});
// #endregion
