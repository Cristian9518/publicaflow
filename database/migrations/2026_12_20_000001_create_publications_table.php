<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_id')->nullable()->unique()->constrained('contents')->nullOnDelete();
            $table->string('title', 180);
            $table->string('slug', 120)->unique();
            $table->string('page_url', 500)->nullable();
            $table->string('category', 30)->index();
            $table->text('summary');
            $table->text('facebook_copy')->nullable();
            $table->text('instagram_copy')->nullable();
            $table->text('threads_copy')->nullable();
            $table->string('youtube_title', 100)->nullable();
            $table->text('youtube_copy')->nullable();
            $table->text('tiktok_copy')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->string('image_alt', 255)->nullable();
            $table->string('media_path', 255)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
    }
};
