<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table): void {
            $table->string('drive_file_id', 120)->nullable()->after('media_path');
            $table->json('drive_slide_ids')->nullable()->after('drive_file_id');
        });
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table): void {
            $table->dropColumn(['drive_file_id', 'drive_slide_ids']);
        });
    }
};
