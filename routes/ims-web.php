<?php

use App\Http\Controllers\ImsWebAppController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| IMS app for iPhone (ZamZam One web app) — owner 2026-12-15 / 2026-12-16
|--------------------------------------------------------------------------
|
| The live web build of ims-app/ at /zamzam-one/ (docs/mobile-app/WEB-IPHONE-PLAN.md
| §5b). Loaded from bootstrap/app.php outside the "web" group: these are app files,
| they need no session, cookie, CSRF or company. Only SecurityHeaders and a throttle.
*/

Route::get('zamzam-one', [ImsWebAppController::class, 'redirect'])->name('ims-web.redirect');

Route::get('zamzam-one/{path?}', [ImsWebAppController::class, 'show'])
    ->where('path', '.*')
    ->name('ims-web.show');
