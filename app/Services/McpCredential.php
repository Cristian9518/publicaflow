<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class McpCredential
{
    public function hash(): string
    {
        $record = DB::table('mcp_credentials')->where('id', 1)->first();

        return $record ? (string) $record->token_hash : (string) config('content.mcp_token_hash', '');
    }

    public function replace(?string $hash): void
    {
        DB::table('mcp_credentials')->updateOrInsert(['id' => 1], ['token_hash' => $hash, 'updated_at' => now()]);
    }
}
