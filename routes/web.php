<?php

use App\Http\Controllers\Outreach\ActionController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/test-cache', function () {
    Cache::put('test_key', 'Redis is working 🎉', 10);
    return Cache::get('test_key');
});

// ── Outreach buttons ──────────────────────────────────────────────────────────
// Signed links from the digest email. GET only shows a page; anything that
// changes data is a POST, so mail scanners that open links do no harm.
Route::middleware('signed')->prefix('outreach')->name('outreach.')->group(function () {
    Route::get('leads/{lead}', [ActionController::class, 'show'])->name('lead');
    Route::post('leads/{lead}', [ActionController::class, 'update']);
    Route::get('unsubscribe/{lead}', [ActionController::class, 'confirmUnsubscribe'])->name('unsubscribe');
    Route::post('unsubscribe/{lead}', [ActionController::class, 'unsubscribe']);
});
