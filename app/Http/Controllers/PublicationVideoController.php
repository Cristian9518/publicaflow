<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Entrega el video del Reel a Meta; solo con URL firmada y temporal. Admite rangos de bytes. */
class PublicationVideoController extends Controller
{
    public function __invoke(Publication $publication): BinaryFileResponse
    {
        $disk = Storage::disk('public');

        abort_unless($publication->media_path && $disk->exists($publication->media_path), 404);

        return response()->file($disk->path($publication->media_path), ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, max-age=300']);
    }
}
