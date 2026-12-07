<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

// #region sjs:store-files.server
Route::post('/api/files', function (Request $request) {
    $validation = Validator::make($request->all(), [
        'files' => 'required|array|min:1',
        'files.*' => 'required|file|max:5120|mimetypes:'
            .'image/png,image/jpeg,image/webp,image/gif,application/pdf',
    ]);
    abort_if($validation->fails(), 422, $validation->errors()->first());
    $ids = [];
    foreach ($request->file('files') as $file) {
        abort_unless($file->isValid(), 400, $file->getErrorMessage());
        $id = (string) Str::uuid();
        // Use a generated storage key and keep the original filename as metadata
        $file->storeAs('', $id, 'uploads');
        DB::table('files')->insert([
            'id' => $id, 'name' => $file->getClientOriginalName(), 'type' => $file->getMimeType(),
        ]);
        $ids[] = $id;
    }

    // Return IDs in upload order so that each ID can be matched to its file
    return response()->json($ids);
});
// #endregion

// #region sjs:store-files.download
Route::get('/api/files/{id}', function (string $id) {
    $file = DB::table('files')->find($id);
    // Use the same status for missing and inaccessible files to conceal their existence
    abort_if(! $file || Gate::denies('read-file', $file), 404);

    // Sandbox the response to block scripts in uploaded documents
    return Storage::disk('uploads')->response($id, $file->name, [
        'Content-Type' => $file->type, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox',
    ]);
});
// #endregion
