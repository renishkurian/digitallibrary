<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ComicController;
use App\Http\Controllers\ShelfController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ComicPlaylistController;
use App\Http\Controllers\PageAudioController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/search', [HomeController::class, 'search'])->middleware('throttle:120,1')->name('search');
Route::get('/random', [HomeController::class, 'random'])->name('random');
Route::get('/offline', [HomeController::class, 'offline'])->name('offline');
Route::get('/library', [ComicController::class, 'index'])->name('comics.index');
Route::get('/calendar', [ComicController::class, 'calendar'])->name('comics.calendar');
Route::get('/comics/{comic}', [ComicController::class, 'show'])->name('comics.show');
Route::get('/comics/{comic}/quick', [ComicController::class, 'quick'])->name('comics.quick');
Route::get('/comics/{comic}/serve', [ComicController::class, 'serve'])->name('comics.serve');
Route::get('/s/{id}', [ComicController::class, 'share'])->name('comics.shared');

Route::get('/shelves', [ShelfController::class, 'index'])->name('shelves.index');
Route::get('/shelves/{shelf}', [ShelfController::class, 'show'])->name('shelves.show');
Route::get('/categories/{category:slug}', [CategoryController::class, 'show'])->name('categories.show');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/goal', [ProfileController::class, 'updateGoal'])->name('profile.goal');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/reading-stats', [UserController::class, 'readingStats'])->name('reading-stats');

    Route::get('/lists', [ComicPlaylistController::class, 'index'])->name('lists.index');
    Route::post('/lists', [ComicPlaylistController::class, 'store'])->name('lists.store');
    Route::get('/lists/{list}', [ComicPlaylistController::class, 'show'])->name('lists.show');
    Route::patch('/lists/{list}', [ComicPlaylistController::class, 'update'])->name('lists.update');
    Route::delete('/lists/{list}', [ComicPlaylistController::class, 'destroy'])->name('lists.destroy');
    Route::post('/lists/{list}/comics', [ComicPlaylistController::class, 'attach'])->name('lists.attach');
    Route::delete('/lists/{list}/comics/{comic}', [ComicPlaylistController::class, 'detach'])->name('lists.detach');
    Route::post('/lists/{list}/reorder', [ComicPlaylistController::class, 'reorder'])->name('lists.reorder');

    Route::post('/comics/{comic}/read', [ComicController::class, 'toggleRead'])->name('comics.toggle-read');
    Route::post('/comics/{comic}/save', [ComicController::class, 'toggleSaved'])->name('comics.save');
    Route::post('/comics/{comic}/page', [ComicController::class, 'updateLastReadPage'])->name('comics.update-page');
    Route::post('/comics/{comic}/sync-time', [ComicController::class, 'syncReadingTime'])->name('comics.sync-time');
    Route::post('/comics/{comic}/shelves', [ComicController::class, 'addToPersonalShelf'])->name('comics.add-to-shelf');
    Route::post('/comics/{comic}/bookmarks', [ComicController::class, 'addBookmark'])->name('comics.add-bookmark');
    Route::delete('/comics/{comic}/bookmarks/{bookmark}', [ComicController::class, 'removeBookmark'])->name('comics.remove-bookmark');

    Route::post('/comics/{comic}/audio/{page}', [PageAudioController::class, 'prepare'])->whereNumber('page')->middleware('throttle:240,1')->name('comics.audio');
    Route::get('/comics/{comic}/audio/{page}', [PageAudioController::class, 'file'])->whereNumber('page')->name('comics.audio.file');

    // Admin Routes
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
});

require __DIR__ . '/auth.php';
