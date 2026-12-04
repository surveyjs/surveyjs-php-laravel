<?php

declare(strict_types=1);

use App\Integration\FilterTree;
use App\Integration\Orders;
use App\Integration\ReadRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// #region sjs:records-query.server
// Map allowed filter and sort fields to database columns and types
$orderFields = [
    'id' => ['id', 'number'], 'customer' => ['customer', 'string'], 'country' => ['country', 'string'],
    'product' => ['product', 'string'], 'quantity' => ['quantity', 'number'], 'amount' => ['amount', 'number'],
    'ordered_on' => ['ordered_on', 'date'], 'status' => ['status', 'string'], 'priority' => ['priority', 'boolean'],
];

// Accept the filter tree in the POST body for a read-only query
Route::post('/api/orders/query', function (Request $request) use ($orderFields) {
    // Use the order ID to break ties so that the order stays consistent across pages
    $read = ReadRequest::from($request, $orderFields, key: 'id');
    $orders = FilterTree::apply(DB::table('orders'), $read->filter, $orderFields);
    // Count all matching orders before taking a page
    $total = $orders->count();
    foreach ($read->sort as [$field, $direction]) {
        FilterTree::orderBy($orders, $orderFields[$field], $direction);
    }
    $records = $orders->skip($read->skip)->take($read->take)->get();

    return ['records' => $records->map(Orders::record(...)), 'total' => $total];
});
// #endregion

// POST /api/orders/count — { filter } → { total }: the Filter Control's "Show N items", without reading the records
Route::post('/api/orders/count', function (Request $request) use ($orderFields) {
    $filter = ReadRequest::filterFrom($request);                                    // 400 { error } unless the body fits

    return ['total' => FilterTree::apply(DB::table('orders'), $filter, $orderFields)->count()];
});
