<?php

declare(strict_types=1);

use App\Integration\StoredJson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

// GET /api/forms/{id} is in load-definition-variables-data.php: Creator reads its .definition.
// This file holds only the PUT, so LINT_DEFINITIONS=true can swap in lint-definition.php.

// #region sjs:creator-load-save.server
Route::put('/api/forms/{id}', function (Request $request, string $id) {
    Gate::authorize('edit-forms');
    // Decode the raw body so that empty JSON objects stay objects
    $definition = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
    StoredJson::put('forms', $id, $definition);

    return response()->noContent();
});
// #endregion
