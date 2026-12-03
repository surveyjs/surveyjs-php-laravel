<?php

declare(strict_types=1);

use App\Integration\Orders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// The list reads with GET /api/orders (routes/examples/records-load.php) and writes one record at a time here.

// #region sjs:records-edit.server
// POST /api/orders — a new record, without id → 201 and the stored record: the list takes the key from it
Route::post('/api/orders', function (Request $request) {
    $values = Orders::values($request);                       // 422 { error }: an unknown field or a wrong type
    $order = Orders::insert(['ordered_on' => now()->toDateString(), 'status' => 'new', ...$values]);   // the server's defaults

    return response()->json($order, 201);
});

// PATCH /api/orders/{id} — only the changed fields: the others keep what the database holds
Route::patch('/api/orders/{id}', function (Request $request, string $id) {
    $values = Orders::values($request, update: true);         // 422 also for an id in the body
    $order = DB::table('orders')->where('id', $id);
    abort_unless($order->exists(), 404, 'Unknown order');
    $order->update($values);

    return response()->noContent();
});

// DELETE /api/orders/{id}
Route::delete('/api/orders/{id}', function (string $id) {
    abort_unless(DB::table('orders')->where('id', $id)->delete(), 404, 'Unknown order');

    return response()->noContent();
});
// #endregion
