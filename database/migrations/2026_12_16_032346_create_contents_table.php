<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_series_id')->nullable()->constrained('content_series')->nullOnDelete();
            $table->string('code', 40)->nullable()->index();
            $table->string('title');
            $table->date('planned_date')->index();
            $table->string('status', 20)->default('pending')->index();
            $table->longText('hook')->nullable();
            $table->longText('cta')->nullable();
            $table->longText('script')->nullable();
            $table->longText('recording_instructions')->nullable();
            $table->longText('editing_instructions')->nullable();
            $table->longText('material_available')->nullable();
            $table->longText('material_pending')->nullable();
            $table->longText('copy_instagram')->nullable();
            $table->longText('copy_facebook')->nullable();
            $table->longText('copy_tiktok')->nullable();
            $table->json('published_links')->nullable();
            $table->longText('notes')->nullable();
            $table->string('import_key', 120)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['content_series_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contents');
    }
};
