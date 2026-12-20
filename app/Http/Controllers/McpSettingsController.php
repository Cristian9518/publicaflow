<?php

namespace App\Http\Controllers;

use App\Mcp\Servers\ContentServer;
use App\Models\User;
use App\Services\McpCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Laravel\Passport\Client;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

class McpSettingsController extends Controller
{
    public function show(McpCredential $credential): Response
    {
        $url = route('mcp.content');
        $oauthUrl = route('mcp.oauth');
        $enabled = (bool) preg_match('/\A[a-f0-9]{64}\z/i', $credential->hash());
        $tools = array_map(function (string $class): array {
            $tool = app($class);

            return ['name' => $tool->name(), 'description' => $tool->description()];
        }, ContentServer::TOOLS);

        $timezone = config('content.timezone', 'America/Bogota');
        $oauthApps = Token::query()
            ->where('revoked', false)
            ->where('expires_at', '>', now())
            ->with('client')
            ->latest('updated_at')
            ->get();
        $emails = User::query()->whereIn('id', $oauthApps->pluck('user_id')->unique())->pluck('email', 'id');
        $oauthApps = $oauthApps
            ->groupBy('client_id')
            ->map(fn ($tokens): array => [
                'client_id' => (string) $tokens->first()->client_id,
                'name' => $tokens->first()->client?->name ?? 'Aplicación MCP',
                'user' => $emails[$tokens->first()->user_id] ?? null,
                'connected_at' => $tokens->min('created_at'),
                'last_used_at' => $tokens->max('updated_at'),
                'expires_at' => $tokens->max('expires_at'),
            ])
            ->values();

        return response()->view('settings.mcp', compact('url', 'oauthUrl', 'enabled', 'tools', 'oauthApps', 'timezone'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function revokeOauth(string $client): RedirectResponse
    {
        $tokens = Token::query()->where('client_id', $client);

        RefreshToken::query()->whereIn('access_token_id', (clone $tokens)->select('id'))->update(['revoked' => true]);
        $tokens->update(['revoked' => true]);
        Client::query()->whereKey($client)->update(['revoked' => true]);

        return redirect()->route('settings.mcp')->with('status', 'Acceso revocado. Esa aplicación ya no puede usar el gestor; para volver a conectarla hay que autorizar de nuevo.');
    }

    public function generate(McpCredential $credential): RedirectResponse
    {
        $token = bin2hex(random_bytes(32));
        $credential->replace(hash('sha256', $token));

        return redirect()->route('settings.mcp')->with('mcp_new_token', $token)->with('status', 'Token generado. El token anterior dejó de funcionar.');
    }

    public function revoke(McpCredential $credential): RedirectResponse
    {
        $credential->replace(null);

        return redirect()->route('settings.mcp')->with('status', 'Token revocado. Los clientes con token dejarán de autenticarse.');
    }
}
