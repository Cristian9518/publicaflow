<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComposerController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\ContentPublishController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\McpSettingsController;
use App\Http\Controllers\PublicationRetryController;
use App\Http\Controllers\PublicationSlideController;
use App\Http\Controllers\PublicationVideoController;
use App\Http\Controllers\SettingsController;
use App\Models\Publication;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:6,1')->name('login.store');
});

Route::get('/publications/{publication}/video.mp4', PublicationVideoController::class)
    ->middleware('signed')
    ->name('publications.video');

Route::get('/publications/{publication}/slides/{index}', PublicationSlideController::class)
    ->whereNumber('index')
    ->middleware('signed')
    ->name('publications.slide');

Route::middleware(['auth', 'admin'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/', fn () => redirect()->route('contents.index'))->name('dashboard');

    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password');

    Route::get('/settings/mcp', [McpSettingsController::class, 'show'])->name('settings.mcp');
    Route::post('/settings/mcp/token', [McpSettingsController::class, 'generate'])->middleware('throttle:6,1')->name('settings.mcp.generate');
    Route::delete('/settings/mcp/token', [McpSettingsController::class, 'revoke'])->middleware('throttle:6,1')->name('settings.mcp.revoke');
    Route::delete('/settings/mcp/oauth/{client}', [McpSettingsController::class, 'revokeOauth'])->middleware('throttle:6,1')->name('settings.mcp.oauth.revoke');

    Route::get('/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::get('/integrations/facebook/redirect', [IntegrationController::class, 'facebookRedirect'])->name('integrations.facebook.redirect');
    Route::get('/integrations/facebook/callback', [IntegrationController::class, 'facebookCallback'])->name('integrations.facebook.callback');
    Route::post('/integrations/facebook/select', [IntegrationController::class, 'facebookSelect'])->name('integrations.facebook.select');
    Route::post('/integrations/facebook/disconnect', [IntegrationController::class, 'facebookDisconnect'])->name('integrations.facebook.disconnect');
    Route::get('/integrations/youtube/redirect', [IntegrationController::class, 'youtubeRedirect'])->name('integrations.youtube.redirect');
    Route::get('/integrations/youtube/callback', [IntegrationController::class, 'youtubeCallback'])->name('integrations.youtube.callback');
    Route::post('/integrations/youtube/disconnect', [IntegrationController::class, 'youtubeDisconnect'])->name('integrations.youtube.disconnect');
    Route::get('/integrations/threads/redirect', [IntegrationController::class, 'threadsRedirect'])->name('integrations.threads.redirect');
    Route::get('/integrations/threads/callback', [IntegrationController::class, 'threadsCallback'])->name('integrations.threads.callback');
    Route::post('/integrations/threads/disconnect', [IntegrationController::class, 'threadsDisconnect'])->name('integrations.threads.disconnect');
    Route::get('/integrations/tiktok/redirect', [IntegrationController::class, 'tiktokRedirect'])->name('integrations.tiktok.redirect');
    Route::get('/integrations/tiktok/callback', [IntegrationController::class, 'tiktokCallback'])->name('integrations.tiktok.callback');
    Route::post('/integrations/tiktok/disconnect', [IntegrationController::class, 'tiktokDisconnect'])->name('integrations.tiktok.disconnect');

    Route::put('/publications/{publication}/channels/{channel}/retry', [PublicationRetryController::class, 'retry'])
        ->whereIn('channel', array_keys(Publication::CHANNELS))
        ->name('publications.retry');

    Route::get('/publicar', [ComposerController::class, 'create'])->name('composer.create');
    Route::post('/publicar', [ComposerController::class, 'store'])->name('composer.store');
    Route::get('/publicar/{publication}', [ComposerController::class, 'edit'])->name('composer.edit');
    Route::put('/publicar/{publication}', [ComposerController::class, 'update'])->name('composer.update');
    Route::put('/publicar/{publication}/cancelar', [ComposerController::class, 'cancel'])->name('composer.cancel');
    Route::delete('/publicar/{publication}', [ComposerController::class, 'destroy'])->name('composer.destroy');

    Route::get('/contents', [ContentController::class, 'index'])->name('contents.index');
    Route::post('/contents', [ContentController::class, 'store'])->name('contents.store');
    Route::put('/contents/{content}', [ContentController::class, 'update'])->name('contents.update');
    Route::put('/contents/{content}/publish', ContentPublishController::class)->name('contents.publish');
});
