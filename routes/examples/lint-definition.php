<?php

declare(strict_types=1);

use App\Integration\StoredJson;
use App\Integration\SurveyJsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

// Used in place of the PUT in creator-load-save.php when LINT_DEFINITIONS=true (routes/examples.php).

// #region sjs:lint-definition.server
Route::put('/api/forms/{id}', function (Request $request, string $id) {
    Gate::authorize('edit-forms');
    // Decode the raw body so that empty JSON objects stay objects
    $definition = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
    $lint = SurveyJsService::post('/schema', $definition, timeout: 10);
    if ($lint->status() === 422 && $lint->json('errors') !== null) {
        return response($lint->body(), 422)->header('Content-Type', 'application/json');
    }
    // Save when the linter reports a clean result or warnings only
    $warningsOnly = $lint->status() === 200 && array_keys((array) $lint->json()) === ['warnings'];
    if (! $warningsOnly && ($lint->status() !== 200 || $lint->body() !== '{}')) {
        SurveyJsService::unexpected('/schema', $lint);
    }
    StoredJson::put('forms', $id, $definition);

    return $warningsOnly ? response()->json(['warnings' => $lint->object()->warnings]) : response()->noContent();
});
// #endregion
