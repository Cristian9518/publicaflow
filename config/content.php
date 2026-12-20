<?php

return [
    'timezone' => env('CONTENT_TIMEZONE', 'America/Bogota'),
    'site_url' => env('CONTENT_SITE_URL', 'http://localhost:8000'),
    'poll_seconds' => (int) env('CONTENT_POLL_SECONDS', 5),
    'utm_campaign' => env('CONTENT_UTM_CAMPAIGN', 'content'),
    'mcp_token_hash' => env('CONTENT_MCP_TOKEN_HASH', ''),
];
