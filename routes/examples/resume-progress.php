<?php

declare(strict_types=1);

use App\Integration\StoredJson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// #region sjs:resume-progress.server
// Return JSON null when the user has no saved progress for this form
Route::get('/api/progress/{formId}', function (string $formId) {
    $key = (Auth::id() ?? abort(401, 'Sign in to load progress')).':'.$formId;
    $json = DB::table('progress')->where('key', $key)->value('json');

    return response($json ?? 'null')->header('Content-Type', 'application/json');
});

// Keep a separate draft for each user and form
Route::put('/api/progress/{formId}', function (Request $request, string $formId) {
    $key = (Auth::id() ?? abort(401, 'Sign in to save progress')).':'.$formId;
    // Decode the raw body so that empty JSON objects stay objects
    $progress = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
    StoredJson::put('progress', $key, $progress);

    return response()->noContent();
});
// #endregion

// #region sjs:resume-progress.delete
Route::delete('/api/progress/{formId}', function (string $formId) {
    $key = (Auth::id() ?? abort(401, 'Sign in to clear progress')).':'.$formId;
    DB::table('progress')->where('key', $key)->delete();

    return response()->noContent();
});
// #endregion
