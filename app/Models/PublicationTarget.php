<?php

namespace App\Models;

use Database\Factories\PublicationTargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'publication_id', 'channel', 'status', 'scheduled_at', 'published_at',
    'external_id', 'external_url', 'attempts', 'last_error', 'progress',
])]
class PublicationTarget extends Model
{
    /** @use HasFactory<PublicationTargetFactory> */
    use HasFactory;

    public const STATUSES = [
        'pending' => 'Pendiente',
        'scheduled' => 'Programado',
        'publishing' => 'Publicando',
        'published' => 'Publicado',
        'failed' => 'Con error',
        'skipped' => 'Omitido',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime', 'progress' => 'array'];
    }

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
