<?php

declare(strict_types=1);

use App\Http\Middleware\DemoUser;
use App\Support\Demo;
use Database\Seeders\OrdersSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Demo only: the catalog and the step pages around the examples. The integration code is in
// routes/examples/<slug>.php; these routes only show it running.

Route::get('/', fn () => view('catalog', ['manifest' => Demo::manifest()]))->name('catalog');

Route::view('/examples/server-pdf/loading', 'examples.pdf-loading');

Route::get('/examples/{slug}', function (Request $request, string $slug) {
    $step = Demo::step($slug) ?? abort(404);
    DemoUser::signInForPage($slug, $request);

    return view('examples.'.$slug, ['step' => $step]);
})->where('slug', '[a-z0-9-]+')->name('example');

// Shared client modules, definitions, samples and the page UI live outside public/: serve only those four folders
Route::get('/shared/{path}', function (string $path) {
    $file = realpath(base_path('shared/'.$path));
    $allowed = array_map(fn ($dir) => realpath(base_path('shared/'.$dir)).DIRECTORY_SEPARATOR, ['client', 'definitions', 'samples', 'ui']);
    abort_unless($file && is_file($file) && collect($allowed)->contains(fn ($dir) => str_starts_with($file, $dir)), 404);

    $type = match (pathinfo($file, PATHINFO_EXTENSION)) {
        'js', 'mjs' => 'text/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'json' => 'application/json',
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
        'jpg', 'jpeg' => 'image/jpeg',
        'pdf' => 'application/pdf',
        'woff2' => 'font/woff2',
        'txt' => 'text/plain; charset=utf-8',
        default => 'application/octet-stream',
    };

    return response()->file($file, ['Content-Type' => $type]);
})->where('path', '.+');

// "What the server stored": a fixed read per step, never arbitrary SQL
Route::get('/demo/stored/{slug}', function (Request $request, string $slug) {
    $stored = Demo::stored($slug, $request) ?? abort(404);

    return response()->json($stored, 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
})->where('slug', '[a-z0-9-]+');

// records-edit's Start over: the seeded orders again (in demo mode, in the visitor's sandbox). The page's fetch
// sends no CSRF token: the web group accepts it as a same-origin request (Sec-Fetch-Site)
Route::post('/demo/orders/reset', function () {
    (new OrdersSeeder)->run();

    return response()->noContent();
});
