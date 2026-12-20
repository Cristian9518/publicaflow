<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Publication;

trait FormatsPublications
{
    /** @return array<string, mixed> */
    protected function publicationSummary(Publication $publication): array
    {
        return [
            'id' => $publication->id,
            'slug' => $publication->slug,
            'title' => $publication->title,
            'category' => $publication->category,
            'status' => $publication->status,
            'scheduled_at' => $publication->scheduled_at?->toIso8601String(),
            'page_url' => $publication->page_url,
            'has_media' => filled($publication->media_path),
            'has_image' => filled($publication->image_path),
            'slides_count' => count($publication->slides ?? []),
            'channels' => $publication->targets->mapWithKeys(fn ($target): array => [$target->channel => [
                'status' => $target->status,
                'url' => $target->external_url,
                'error' => $target->last_error,
            ]])->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function publicationDetail(Publication $publication): array
    {
        return [
            ...$publication->only([
                'id', 'slug', 'title', 'category', 'summary', 'page_url',
                'facebook_copy', 'instagram_copy', 'threads_copy',
                'youtube_title', 'youtube_copy', 'tiktok_copy', 'image_alt', 'status',
            ]),
            'has_media' => filled($publication->media_path),
            'has_image' => filled($publication->image_path),
            'slides_count' => count($publication->slides ?? []),
            'scheduled_at' => $publication->scheduled_at?->toIso8601String(),
            'created_at' => $publication->created_at?->toIso8601String(),
            'updated_at' => $publication->updated_at?->toIso8601String(),
            'channels' => $publication->targets->mapWithKeys(fn ($target): array => [$target->channel => [
                'status' => $target->status,
                'scheduled_at' => $target->scheduled_at?->toIso8601String(),
                'published_at' => $target->published_at?->toIso8601String(),
                'url' => $target->external_url,
                'error' => $target->last_error,
            ]])->all(),
        ];
    }
}
