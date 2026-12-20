<?php

namespace App\Mcp\Tools;

use App\Models\Publication;
use App\Models\SocialConnection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-connected-networks')]
#[Description('Muestra qué redes sociales están conectadas en Integraciones y los canales disponibles. No expone tokens ni datos secretos. Solo lectura.')]
#[IsReadOnly]
class ListConnectedNetworksTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response
    {
        $connections = SocialConnection::query()
            ->whereIn('provider', ['facebook', 'instagram', 'threads', 'youtube', 'tiktok'])
            ->get()
            ->keyBy('provider');

        $networks = collect(['facebook', 'instagram', 'threads', 'youtube', 'tiktok'])
            ->mapWithKeys(function (string $provider) use ($connections): array {
                $connection = $connections->get($provider);

                return [$provider => [
                    'connected' => $connection?->status === 'active',
                    'account' => $connection?->name,
                    'status' => $connection?->status ?? 'not_connected',
                ]];
            })
            ->all();

        return Response::json([
            'networks' => $networks,
            'available_channels' => array_keys(Publication::CHANNELS),
        ]);
    }
}
