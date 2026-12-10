<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->timestamp('image_archived_at')->nullable();
            $table->timestamp('image_archive_next_attempt_at')->nullable();
            $table->index(['image_archived_at', 'image_archive_next_attempt_at', 'id'], 'generations_image_archive_index');
        });
    }

    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropIndex('generations_image_archive_index');
            $table->dropColumn(['image_archived_at', 'image_archive_next_attempt_at']);
        });
    }
};
