<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SPA fallback (Nuxt static build in public/)
|--------------------------------------------------------------------------
|
| Existing files (index.html, _nuxt/*, storage/*, …) are served directly by
| the web server. Deep links without a prerendered file hit this catch-all.
|
*/

Route::get('/{any?}', function () {
    $spa = public_path('index.html');

    abort_unless(
        File::exists($spa),
        503,
        'Frontend not built. Run: ./scripts/build-frontend.sh',
    );

    return response(File::get($spa), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
    ]);
})->where('any', '.*');
