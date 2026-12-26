<?php

// For apps, under /api/v1. The controllers are those of the website; PlainJson turns their pages into JSON.

use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ComicController;
use App\Http\Controllers\ComicPlaylistController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PageAudioController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShelfController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::post('/session', [SessionController::class, 'store'])->middleware('throttle:20,1')->name('session.store');

    Route::middleware(['auth:sanctum', 'throttle:600,1'])->group(function () {
        Route::get('/session', [SessionController::class, 'show'])->name('session.show');
        Route::delete('/session', [SessionController::class, 'destroy'])->name('session.destroy');

        Route::get('/home', [HomeController::class, 'index'])->name('home');
        Route::get('/search', [HomeController::class, 'search'])->name('search');
        Route::get('/random', [HomeController::class, 'random'])->name('random');
        Route::get('/library', [ComicController::class, 'index'])->name('comics.index');
        Route::get('/calendar', [ComicController::class, 'calendar'])->name('comics.calendar');
        Route::get('/shelves', [ShelfController::class, 'index'])->name('shelves.index');
        Route::get('/shelves/{shelf}', [ShelfController::class, 'show'])->name('shelves.show');
        Route::get('/categories/{category:slug}', [CategoryController::class, 'show'])->name('categories.show');

        Route::prefix('/comics/{comic}')->name('comics.')->group(function () {
            Route::get('/', [ComicController::class, 'show'])->name('show');
            Route::get('/quick', [ComicController::class, 'quick'])->name('quick');
            Route::get('/file', [ComicController::class, 'serve'])->name('file');
            Route::post('/audio/{page}', [PageAudioController::class, 'prepare'])->whereNumber('page')->name('audio');
            Route::get('/audio/{page}', [PageAudioController::class, 'file'])->whereNumber('page')->name('audio.file');
            Route::post('/read', [ComicController::class, 'toggleRead'])->name('toggle-read');
            Route::post('/save', [ComicController::class, 'toggleSaved'])->name('save');
            Route::post('/sync-time', [ComicController::class, 'syncReadingTime'])->name('sync-time');
            Route::post('/shelves', [ComicController::class, 'addToPersonalShelf'])->name('add-to-shelf');
            Route::post('/bookmarks', [ComicController::class, 'addBookmark'])->name('add-bookmark');
            Route::delete('/bookmarks/{bookmark}', [ComicController::class, 'removeBookmark'])->name('remove-bookmark');
        });

        Route::get('/lists', [ComicPlaylistController::class, 'index'])->name('lists.index');
        Route::post('/lists', [ComicPlaylistController::class, 'store'])->name('lists.store');
        Route::get('/lists/{list}', [ComicPlaylistController::class, 'show'])->name('lists.show');
        Route::patch('/lists/{list}', [ComicPlaylistController::class, 'update'])->name('lists.update');
        Route::delete('/lists/{list}', [ComicPlaylistController::class, 'destroy'])->name('lists.destroy');
        Route::post('/lists/{list}/comics', [ComicPlaylistController::class, 'attach'])->name('lists.attach');
        Route::delete('/lists/{list}/comics/{comic}', [ComicPlaylistController::class, 'detach'])->name('lists.detach');
        Route::post('/lists/{list}/reorder', [ComicPlaylistController::class, 'reorder'])->name('lists.reorder');

        Route::get('/reading-stats', [UserController::class, 'readingStats'])->name('reading-stats');
        Route::put('/profile/goal', [ProfileController::class, 'updateGoal'])->name('profile.goal');

        Route::middleware('admin')->prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
    });
});
