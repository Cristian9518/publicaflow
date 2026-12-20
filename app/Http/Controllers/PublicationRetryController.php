<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PublicationRetryController extends Controller
{
    /** Vuelve a poner en cola un canal que falló, sin tocar los demás canales. */
    public function retry(Publication $publication, string $channel): RedirectResponse
    {
        $target = $publication->targets()->where('channel', $channel)->where('status', 'failed')->first();

        if (! $target) {
            return back()->with('error', 'Ese canal no está en error.');
        }

        DB::transaction(function () use ($publication, $target): void {
            $target->update(['status' => 'scheduled', 'scheduled_at' => now(), 'attempts' => 0, 'last_error' => null, 'progress' => null]);

            if ($publication->status !== 'published') {
                $publication->update(['status' => 'scheduled', 'scheduled_at' => $publication->scheduled_at ?? now()]);
            }
        });

        return back()->with('status', 'Reintento en cola: en menos de un minuto verás el resultado en el canal.');
    }
}
