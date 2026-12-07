<?php

declare(strict_types=1);

use App\Integration\StoredJson;
use App\Integration\SurveyJsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// Used in place of save-response.php when VALIDATE_RESPONSES=true (routes/examples.php).
// The service is SurveyJS Server, next to this app: see docker-compose.yml and config/surveyjs.php.

// #region sjs:validate-response.server
Route::post('/api/responses', function (Request $request) {
    // Decode the raw body so that empty JSON objects stay objects
    $body = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
    abort_unless(is_object($body) && is_string($body->formId ?? null) && is_object($body->data ?? null), 400, 'Expected { formId, data } with an answers object');
    // Validate against the stored form schema
    $definition = DB::table('forms')->where('key', $body->formId ?? null)->value('json') ?? abort(404, 'Unknown form');
    $check = SurveyJsService::post('/response', ['schema' => json_decode($definition), 'response' => $body->data ?? null], timeout: 10);
    if ($check->status() === 422 && $check->json('errors') !== null && ! array_key_exists('warnings', $check->json())) {
        return response()->json(['errors' => $check->object()->errors], 400);
    }
    // An empty JSON object is the validator's success result
    if ($check->status() !== 200 || $check->body() !== '{}') {
        SurveyJsService::unexpected('/response', $check, $check->status() === 422 && $check->json('warnings') !== null ? 'The stored definition has errors' : 'SurveyJS service error');
    }
    $id = StoredJson::insertResponse($body->formId, $body->data);

    return response()->json(['id' => $id], 201);
});
// #endregion
