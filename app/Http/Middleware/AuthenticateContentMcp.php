<?php

namespace App\Http\Middleware;

use App\Services\McpCredential;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateContentMcp
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedHash = app(McpCredential::class)->hash();

        if (! preg_match('/\A[a-f0-9]{64}\z/i', $expectedHash)) {
            return response()->json(['message' => 'MCP authentication is not configured.'], 503);
        }

        $authorization = (string) $request->header('Authorization', '');

        if (! preg_match('/\ABearer ([a-f0-9]{64})\z/i', $authorization, $matches)
            || ! hash_equals(strtolower($expectedHash), hash('sha256', $matches[1]))) {
            return response()->json(
                ['message' => 'Unauthenticated.'],
                401,
                ['WWW-Authenticate' => 'Bearer realm="PublicaFlow MCP"'],
            );
        }

        return $next($request);
    }
}
