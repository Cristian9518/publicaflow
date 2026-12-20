<?php

namespace App\Services\Publishing;

use App\Jobs\PublishPublicationTarget;
use App\Models\PublicationTarget;

class PublicationDispatcher
{
    public const MAX_ATTEMPTS = 5;

    public const STALE_MINUTES = 15;

    public const RETRY_STEP_MINUTES = 5;

    /** Encola los canales vencidos. Devuelve cuántos trabajos se enviaron a la cola. */
    public function dispatchDue(): int
    {
        $this->releaseStale();

        $due = PublicationTarget::query()
            ->with('publication.targets')
            ->whereHas('publication', fn ($query) => $query->where('status', 'scheduled'))
            ->where(function ($query): void {
                $query->where(fn ($inner) => $inner->where('status', 'scheduled')->where('scheduled_at', '<=', now()))
                    ->orWhere(fn ($inner) => $inner->where('status', 'failed')->where('attempts', '<', self::MAX_ATTEMPTS));
            })
            ->get()
            ->filter(fn (PublicationTarget $target): bool => $this->isReady($target));

        foreach ($due as $target) {
            PublishPublicationTarget::dispatch($target->id);
        }

        return $due->count();
    }

    private function isReady(PublicationTarget $target): bool
    {
        if ($target->status === 'failed'
            && $target->updated_at->gt(now()->subMinutes($target->attempts * self::RETRY_STEP_MINUTES))) {
            return false;
        }

        return true;
    }

    private function releaseStale(): void
    {
        PublicationTarget::query()
            ->where('status', 'publishing')
            ->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => 'failed', 'last_error' => 'El intento anterior no terminó; se reintentará.']);
    }
}
