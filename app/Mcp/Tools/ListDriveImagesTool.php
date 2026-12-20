<?php

namespace App\Mcp\Tools;

use App\Services\Drive\DriveFolder;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Name('list-drive-images')]
#[Description('Lista las imágenes (JPG, PNG o WebP) de la carpeta «Por publicar» de Drive del titular, con su id y nombre, para armar un carrusel. Solo lectura.')]
class ListDriveImagesTool extends Tool
{
    public function handle(DriveFolder $drive): Response
    {
        try {
            return Response::json(['images' => $drive->pendingImages()]);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
