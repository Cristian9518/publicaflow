<?php

use App\Http\Middleware\AuthenticateContentMcp;
use App\Mcp\Servers\ContentServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Route::middleware(['throttle:120,1', AuthenticateContentMcp::class])->group(function (): void {
    Mcp::web('/mcp/content', ContentServer::class)->name('mcp.content');
});

// Mismo servidor para ChatGPT y Claude, que entran con OAuth (Passport).
Mcp::oauthRoutes(registration: false);
// El registro dinámico de clientes es público por especificación: limita altas masivas.
Route::post('/oauth/register', \Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController::class)
    ->middleware('throttle:20,1')
    ->name('mcp.oauth.register');

Route::middleware(['throttle:120,1', 'auth:api', 'admin'])->group(function (): void {
    Mcp::web('/mcp/oauth', ContentServer::class)->name('mcp.oauth');
});
