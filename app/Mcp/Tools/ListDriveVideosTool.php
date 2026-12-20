<?php

namespace App\Mcp\Tools;

use App\Services\Drive\DriveFolder;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Name('list-drive-videos')]
#[Description('Lista los videos MP4 de la carpeta «Por publicar» de Drive del titular, con su id, nombre y peso. Solo lectura.')]
class ListDriveVideosTool extends Tool
{
    public function handle(DriveFolder $drive): Response
    {
        try {
            return Response::json(['videos' => $drive->pendingVideos()]);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
