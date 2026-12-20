<?php

namespace App\Models;

use Database\Factories\PublicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'content_id', 'title', 'slug', 'page_url', 'category', 'summary',
    'facebook_copy', 'instagram_copy', 'threads_copy', 'youtube_title', 'youtube_copy', 'tiktok_copy',
    'image_path', 'image_alt', 'media_path', 'drive_file_id', 'drive_slide_ids', 'slides', 'status', 'scheduled_at', 'created_by',
])]
class Publication extends Model
{
    /** @use HasFactory<PublicationFactory> */
    use HasFactory;

    public const CATEGORIES = [
        'site_post' => 'Publicación del sitio',
        'content' => 'Contenido del calendario',
        'social_post' => 'Publicación en redes',
    ];

    public const STATUSES = [
        'draft' => 'Borrador',
        'ready' => 'Lista para revisión',
        'approved' => 'Aprobada',
        'scheduled' => 'Programada',
        'published' => 'Publicada',
        'archived' => 'Archivada',
    ];

    public const CHANNELS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'threads' => 'Threads',
        'facebook_reel' => 'Facebook Reel',
        'instagram_reel' => 'Instagram Reel',
        'threads_video' => 'Threads video',
        'facebook_carousel' => 'Facebook carrusel',
        'instagram_carousel' => 'Instagram carrusel',
        'threads_carousel' => 'Threads carrusel',
        'youtube' => 'YouTube',
        'tiktok' => 'TikTok',
    ];

    /** Conexión social que usa cada canal (videos, Reels, carruseles y video de Threads usan la de su red). */
    public static function providerFor(string $channel): string
    {
        return str_replace(['_reel', '_video', '_carousel'], '', $channel);
    }

    protected function casts(): array
    {
        return ['scheduled_at' => 'immutable_datetime', 'slides' => 'array', 'drive_slide_ids' => 'array'];
    }

    public function targets(): HasMany
    {
        return $this->hasMany(PublicationTarget::class);
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Enlace que se comparte en redes: la página del propio sitio indicada al publicar. */
    public function publicUrl(): string
    {
        if ($this->page_url) {
            return $this->page_url;
        }

        return rtrim((string) config('content.site_url'), '/').'/';
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function target(string $channel): ?PublicationTarget
    {
        return $this->targets->firstWhere('channel', $channel);
    }
}
