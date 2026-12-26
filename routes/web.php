<?php

use App\Http\Controllers\AlbumListAlbumController;
use App\Http\Controllers\AlbumListController;
use App\Http\Controllers\AlbumListImageController;
use App\Http\Controllers\AlbumListMembershipController;
use App\Http\Controllers\AlbumListShareController;
use App\Http\Controllers\AlbumReviewController;
use App\Http\Controllers\Auth\DevLoginController;
use App\Http\Controllers\Auth\SpotifyAuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SharedAlbumListController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SpotifySearchController;
use App\Http\Middleware\EnsureUserIsAllowlisted;
use App\Support\PageMeta;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/robots.txt', RobotsController::class)->name('robots');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::middleware('guest')->group(function (): void {
    /** The only page Circles wants indexed, so it carries the marketing meta. */
    Route::get('/login', fn () => Inertia::render('Auth/Login', [
        'devLoginUrl' => Route::has('dev.login') ? route('dev.login') : null,
    ])->withViewData(['meta' => PageMeta::landing()]))->name('login');
    Route::get('/auth/spotify/redirect', [SpotifyAuthController::class, 'redirect'])->name('spotify.redirect');

    /** Never registered unless opted in, so production has no route to reach at all. */
    if (DevLoginController::isEnabled()) {
        Route::post('/dev/login', DevLoginController::class)->name('dev.login');
    }
});

Route::get('/auth/spotify/callback', [SpotifyAuthController::class, 'callback'])->name('spotify.callback');

/** Open to everyone, account or not. Reaches exactly one list and nothing around it. */
Route::get('/shared/{shareHash}', SharedAlbumListController::class)
    ->where('shareHash', '[A-Za-z0-9]+')
    ->name('lists.shared');

Route::middleware(['auth', EnsureUserIsAllowlisted::class])->group(function (): void {
    Route::post('/logout', [SpotifyAuthController::class, 'logout'])->name('logout');
    Route::get('/auth/spotify/reconnect', [SpotifyAuthController::class, 'reconnect'])->name('spotify.reconnect');

    Route::get('/', HomeController::class)->name('home');
    Route::get('/lists', [AlbumListController::class, 'index'])->name('lists.index');
    Route::get('/lists/search', [AlbumListController::class, 'search'])->name('lists.search');
    Route::post('/lists', [AlbumListController::class, 'store'])->name('lists.store');
    Route::get('/lists/{listSlug}', [AlbumListController::class, 'show'])
        ->where('listSlug', '[a-z0-9-]+')
        ->name('lists.show');
    Route::post('/lists/{albumList:id}/refresh', [AlbumListController::class, 'refresh'])->name('lists.refresh');
    Route::post('/lists/{albumList:id}/share', [AlbumListShareController::class, 'store'])->name('lists.share.store');
    Route::put('/lists/{albumList:id}/share', [AlbumListShareController::class, 'update'])->name('lists.share.update');
    Route::delete('/lists/{albumList:id}/share', [AlbumListShareController::class, 'destroy'])->name('lists.share.destroy');
    Route::post('/lists/{albumList:id}/image', [AlbumListImageController::class, 'store'])->name('lists.image.store');
    Route::delete('/lists/{albumList:id}/image', [AlbumListImageController::class, 'destroy'])->name('lists.image.destroy');
    Route::patch('/lists/{albumList:id}/sort', [AlbumListController::class, 'updateSort'])->name('lists.sort.update');
    Route::patch('/lists/{albumList:id}/view', [AlbumListController::class, 'updateView'])->name('lists.view.update');
    Route::put('/lists/{albumList:id}', [AlbumListController::class, 'update'])->name('lists.update');
    Route::delete('/lists/{albumList:id}', [AlbumListController::class, 'destroy'])->name('lists.destroy');

    Route::post('/lists/{albumList:id}/albums', [AlbumListAlbumController::class, 'store'])->name('lists.albums.store');
    Route::put('/lists/{albumList:id}/albums/reorder', [AlbumListAlbumController::class, 'reorder'])->name('lists.albums.reorder');
    Route::post('/lists/{albumList:id}/albums/{album}/move', [AlbumListAlbumController::class, 'move'])->name('lists.albums.move');
    Route::post('/lists/{albumList:id}/albums/{album}/copy', [AlbumListAlbumController::class, 'copy'])->name('lists.albums.copy');
    Route::patch('/lists/{albumList:id}/albums/{album}', [AlbumListAlbumController::class, 'update'])->name('lists.albums.update');
    Route::delete('/lists/{albumList:id}/albums/{album}', [AlbumListAlbumController::class, 'destroy'])->name('lists.albums.destroy');
    Route::post('/lists/{albumList:id}/albums/{album}/review', [AlbumReviewController::class, 'store'])->name('lists.albums.review.store');
    Route::delete('/lists/{albumList:id}/albums/{album}/review', [AlbumReviewController::class, 'destroy'])->name('lists.albums.review.destroy');

    Route::get('/albums/{album}/list-memberships', AlbumListMembershipController::class)->name('albums.list-memberships');

    Route::get('/spotify/search/albums', [SpotifySearchController::class, 'albums'])->name('spotify.search.albums');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings/tokens', [SettingsController::class, 'createToken'])->name('settings.tokens.store');
    Route::delete('/settings/tokens/{token}', [SettingsController::class, 'destroyToken'])->name('settings.tokens.destroy');
});
