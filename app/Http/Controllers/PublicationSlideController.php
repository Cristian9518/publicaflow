<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use App\Services\Publishing\SlideImage;
use Illuminate\Http\Response;
use Throwable;

/** Entrega a Meta una imagen del carrusel como JPEG; solo con URL firmada y temporal. */
class PublicationSlideController extends Controller
{
    public function __invoke(Publication $publication, int $index, SlideImage $slides): Response
    {
        try {
            $jpeg = $slides->jpeg($publication, $index);
        } catch (Throwable) {
            abort(404);
        }

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=300']);
    }
}
