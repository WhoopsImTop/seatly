<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SPA fallback (Nuxt static build in public/)
|--------------------------------------------------------------------------
|
| Deep links without a prerendered HTML file (e.g. /book/{slug}) must get
| Nuxt's SPA shell (200.html) — not the prerendered homepage (index.html),
| which always redirects to /login or /dashboard.
|
*/

Route::get('/{any?}', function () {
    foreach (['200.html', 'index.html'] as $file) {
        $path = public_path($file);

        if (File::exists($path)) {
            return response(File::get($path), 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]);
        }
    }

    abort(503, 'Frontend not built. Run: ./scripts/build-frontend.sh');
})->where('any', '.*');
