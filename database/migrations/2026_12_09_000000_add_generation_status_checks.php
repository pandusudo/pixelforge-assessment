<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->timestamp('next_status_check_at')->nullable()->index();
            $table->unsignedInteger('status_check_failures')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropIndex(['next_status_check_at']);
            $table->dropColumn(['next_status_check_at', 'status_check_failures']);
        });
    }
};
