<?php

return [

    'facebook' => [
        'app_id' => env('FACEBOOK_APP_ID', ''),
        'app_secret' => env('FACEBOOK_APP_SECRET', ''),
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v27.0'),
        'login_config_id' => env('FACEBOOK_LOGIN_CONFIG_ID', ''),
    ],

    'threads' => [
        'app_id' => env('THREADS_APP_ID', ''),
        'app_secret' => env('THREADS_APP_SECRET', ''),
    ],

    'drive' => [
        'folder_id' => env('GOOGLE_DRIVE_FOLDER_ID', ''),
        'key_file' => env('GOOGLE_DRIVE_KEY_FILE') ?: storage_path('app/private/google-drive.json'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_CLIENT_SECRET', ''),
    ],

    'zernio' => [
        'api_key' => env('ZERNIO_API_KEY', ''),
        'profile_id' => env('ZERNIO_PROFILE_ID', ''),
        'base_url' => env('ZERNIO_BASE_URL', 'https://api.zernio.com/v2'),
    ],

];
