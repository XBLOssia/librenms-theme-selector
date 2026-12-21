<?php

use Illuminate\Support\Facades\Route;
use Xblossia\ThemeSelector\Http\Controllers\PickerController;

// Every logged-in user picks their own skin.
Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('plugin/theme-selector', [PickerController::class, 'index'])->name('theme-selector.index');
    Route::post('plugin/theme-selector', [PickerController::class, 'store'])->name('theme-selector.store');
    Route::get('plugin/theme-selector/preview/{id}', [PickerController::class, 'preview'])
        ->where('id', '[a-z0-9][a-z0-9-]{0,62}')
        ->name('theme-selector.preview');
});

// Instance-wide settings and skin management: LibreNMS's own admin role
// (docs/PLUGIN.md, Decisions). All of these are POST, so they carry the web
// group's CSRF check. Give each rate-limited action a separate prefix because
// Laravel's default counter is shared across routes for the same signed-in user.
// Skin ids in URLs follow the same slug rules as the manifest.
Route::middleware(['web', 'auth', 'can:admin'])->group(function (): void {
    Route::post('plugin/theme-selector/update/check', [PickerController::class, 'checkUpdate'])
        ->middleware('throttle:6,1,theme-selector.update.check:')->name('theme-selector.update.check');
    Route::post('plugin/theme-selector/update/install', [PickerController::class, 'installUpdate'])
        ->middleware('throttle:3,1,theme-selector.update.install:')->name('theme-selector.update.install');
    Route::post('plugin/theme-selector/default', [PickerController::class, 'setDefault'])->name('theme-selector.default');
    Route::post('plugin/theme-selector/skins', [PickerController::class, 'upload'])
        ->middleware('throttle:12,1,theme-selector.upload:')
        ->name('theme-selector.upload');
    Route::post('plugin/theme-selector/skins/{id}/delete', [PickerController::class, 'delete'])
        ->where('id', '[a-z0-9][a-z0-9-]{0,62}')
        ->middleware('throttle:30,1,theme-selector.delete:')
        ->name('theme-selector.delete');
});
