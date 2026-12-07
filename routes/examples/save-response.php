<?php

declare(strict_types=1);

use App\Integration\StoredJson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// #region sjs:save-response.server
Route::post('/api/responses', function (Request $request) {
    // Decode the raw body so that empty JSON objects stay objects
    $body = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
    abort_unless(isset($body->formId, $body->data), 400, 'Expected { formId, data }');

    $id = StoredJson::insertResponse($body->formId, $body->data);

    return response()->json(['id' => $id], 201);
});
// #endregion
