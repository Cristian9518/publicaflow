<?php

return [
    'redirect_domains' => [
        'https://chatgpt.com',
        'https://chat.openai.com',
        'https://platform.openai.com',
        'https://claude.ai',
        'https://claude.com',
        'http://localhost',
        'http://127.0.0.1',
    ],

    'custom_schemes' => ['claude', 'cursor', 'vscode'],

    'authorization_server' => null,

    'tool_search' => [
        'max_tool_calls' => 10,
        'max_output_bytes' => 65_536,
    ],
];
