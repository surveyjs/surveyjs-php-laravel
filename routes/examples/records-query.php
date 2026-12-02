<?php

declare(strict_types=1);

use App\Integration\FilterTree;
use App\Integration\Orders;
use App\Integration\ReadRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// #region sjs:records-query.server
// The fields a client may filter and sort by: name => [column, type]. Code: a request never names a column
$orderFields = [
    'id' => ['id', 'number'], 'customer' => ['customer', 'string'], 'country' => ['country', 'string'],
    'product' => ['product', 'string'], 'quantity' => ['quantity', 'number'], 'amount' => ['amount', 'number'],
    'ordered_on' => ['ordered_on', 'date'], 'status' => ['status', 'string'], 'priority' => ['priority', 'boolean'],
];

// POST /api/orders/query — { skip, take, filter, sort } → { records, total }. It only reads: POST carries the JSON tree
Route::post('/api/orders/query', function (Request $request) use ($orderFields) {
    $read = ReadRequest::from($request, $orderFields, key: 'id');                    // 400 { error } unless the body fits
    $orders = FilterTree::apply(DB::table('orders'), $read->filter, $orderFields);   // the tree as where()s, values bound
    $total = $orders->count();
    foreach ($read->sort as [$field, $direction]) {                                  // the list's sort, then the key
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
