<?php

declare(strict_types=1);

use App\Integration\StoredJson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// #region sjs:load-definition-variables-data.server
Route::get('/claim', function () {
    $definition = json_decode(file_get_contents(base_path('shared/definitions/load-definition-variables-data.json')));
    $user = Auth::user();
    $variables = ['user' => ['name' => $user?->name, 'plan' => $user?->plan]];

    // Use Js::from() in the Blade template to embed the schema and variables
    return view('examples.load-definition-variables-data', compact('definition', 'variables'));
});

Route::get('/api/forms/{id}', function (Request $request, string $id) {
    $user = Auth::user();
    $definition = DB::table('forms')->where('key', $id)->value('json') ?? abort(404, 'Unknown form');
    $record = DB::table('responses')->where('id', $request->query('record'))
        ->when($id === 'claim-request', fn ($q) => $q->where('form_id', 'claim')->where('data->customer_email', $user?->email));
    $data = $request->filled('record') ? $record->value('data') : null;

    return StoredJson::response([
        'definition' => json_decode($definition),
        'variables' => ['user' => ['name' => $user?->name, 'plan' => $user?->plan]],
        // Return an empty JSON object when there are no saved answers
        'data' => $data === null ? new stdClass : json_decode($data),
    ]);
});
// #endregion
