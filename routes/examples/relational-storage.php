<?php

declare(strict_types=1);

use App\Integration\StoredJson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// #region sjs:relational-storage.server
Route::post('/api/claims', function (Request $request) {
    // Decode the raw body so that empty JSON objects stay objects
    $body = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
    abort_unless(isset($body->data, $body->definitionVersion), 400, 'Expected { data, definitionVersion }');

    // Save the full response and its queryable columns in one transaction
    $id = DB::transaction(function () use ($body) {
        $responseId = StoredJson::insertResponse('claim', $body->data, [
            'definition_version' => $body->definitionVersion,
        ]);
        DB::table('claims')->insert([
            'response_id' => $responseId,
            'customer_email' => $body->data->customer_email ?? null,
            'amount' => $body->data->amount ?? null,
        ]);

        return $responseId;
    });

    return response()->json(['id' => $id], 201);
});
// #endregion
