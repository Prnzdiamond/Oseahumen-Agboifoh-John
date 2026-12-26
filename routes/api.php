<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\OwnerController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TechnologyController;
use App\Http\Controllers\IconController;
use App\Http\Controllers\Outreach\ApiController as OutreachController;

Route::get('projects/meta',   [ProjectController::class, 'meta']);   // ← new
Route::group(['middleware' => 'validate.origin'], function () {

    // ── Owner ─────────────────────────────────────────────────────────────────
    Route::get('owner', [OwnerController::class, 'show']);

    // ── Projects ──────────────────────────────────────────────────────────────
    // IMPORTANT: 'projects/meta' MUST be declared before 'projects/{slug}'
    // otherwise Laravel's router treats "meta" as a slug value.
    Route::get('projects',        [ProjectController::class, 'index']);
    Route::get('projects/{slug}', [ProjectController::class, 'show']);

    // ── Contact ───────────────────────────────────────────────────────────────
    Route::post('contact', [ContactController::class, 'send']);

    // ── Technology catalog ────────────────────────────────────────────────────
    Route::get('technologies', [TechnologyController::class, 'index']);

    // ── Icon catalog ─────────────────────────────────────────────────────────
    Route::get('icons',            [IconController::class, 'index']);
    Route::get('icons/{name}/svg', [IconController::class, 'svg']);
});

// ── Outreach routine ──────────────────────────────────────────────────────────
// Outside validate.origin: the routine is a server, not a browser, and proves
// itself with its own bearer token instead.
Route::middleware(['throttle:30,1', 'outreach.token'])->prefix('outreach')->group(function () {
    Route::get('brief', [OutreachController::class, 'brief']);
    Route::post('leads', [OutreachController::class, 'store']);
});
