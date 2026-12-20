<?php

namespace App\Services\Publishing;

class SocialUtm
{
    private const MEDIUMS = ['facebook' => 'organic_social', 'instagram' => 'organic_social', 'threads' => 'organic_social'];

    /** Añade parámetros UTM solo al enlace compartido; la URL canónica queda limpia. */
    public static function link(string $url, string $channel, string $slug, ?string $campaign = null): string
    {
        $campaign ??= (string) config('content.utm_campaign', 'content');

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query([
            'utm_source' => $channel,
            'utm_medium' => self::MEDIUMS[$channel] ?? 'social',
            'utm_campaign' => $campaign,
            'utm_content' => $slug,
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
