<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\UpdateController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('activity', ActivityController::class)->name('activity');

    Route::get('/', [SiteController::class, 'index'])->name('sites.index');
    Route::get('sites/create', [SiteController::class, 'create'])->name('sites.create');
    Route::post('sites', [SiteController::class, 'store'])->name('sites.store');

    Route::middleware('can:manage,site')->prefix('sites/{site}')->scopeBindings()->group(function () {
        Route::get('/', [SiteController::class, 'show'])->name('sites.show');
        Route::get('edit', [SiteController::class, 'edit'])->name('sites.edit');
        Route::put('/', [SiteController::class, 'update'])->name('sites.update');
        Route::delete('/', [SiteController::class, 'destroy'])->name('sites.destroy');
        Route::post('sync', [SiteController::class, 'sync'])->name('sites.sync');
        Route::delete('host-key', [SiteController::class, 'forgetHost'])->name('sites.forget-host');

        Route::post('updates', [UpdateController::class, 'store'])->name('updates.store');
        Route::get('updates/{update}', [UpdateController::class, 'show'])->name('updates.show');
        Route::post('updates/{update}/rollback', [UpdateController::class, 'rollBack'])->name('updates.rollback');
    });
});
