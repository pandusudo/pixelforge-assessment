<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->string('submission_status')->nullable();
            $table->unsignedTinyInteger('submission_attempts')->default(0);
            $table->boolean('submission_ambiguous')->default(false);
            $table->string('submission_error')->nullable();
            $table->index(['submission_status', 'retry_at']);
        });

        DB::table('generations')->whereNull('pixelforge_id')->whereNotNull('submission_id')
            ->whereNotNull('credit_reservation_quarter_nanodollars')->update([
                'submission_status' => 'sending',
                'submission_ambiguous' => true,
                'retry_at' => now(),
            ]);
    }

    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropIndex(['submission_status', 'retry_at']);
            $table->dropColumn(['submission_status', 'submission_attempts', 'submission_ambiguous', 'submission_error']);
        });
    }
};
