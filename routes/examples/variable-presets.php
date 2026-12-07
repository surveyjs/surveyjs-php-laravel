<?php

declare(strict_types=1);

use App\Integration\StoredJson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

// #region sjs:variable-presets.server
Route::get('/api/variable-presets/{formId}', function (string $formId) {
    $json = DB::table('variable_presets')->where('key', $formId)->value('json') ?? '[]';

    return response($json)->header('Content-Type', 'application/json');
});

Route::put('/api/variable-presets/{formId}', function (Request $request, string $formId) {
    Gate::authorize('edit-forms');
    // Decode the raw body so that empty JSON objects stay objects
    $presets = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
    StoredJson::put('variable_presets', $formId, $presets);

    return response()->noContent();
});
// #endregion
