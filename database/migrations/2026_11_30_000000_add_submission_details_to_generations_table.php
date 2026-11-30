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
            $table->string('pixelforge_id', 64)->nullable()->change();
            $table->uuid('submission_id')->nullable()->unique();
            $table->string('size')->nullable();
            $table->string('quality')->nullable();
            $table->json('reference_images')->nullable();
            $table->unsignedBigInteger('estimate_minimum_microdollars')->nullable();
            $table->unsignedBigInteger('estimate_maximum_microdollars')->nullable();
            $table->timestamp('retry_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropUnique(['submission_id']);
            $table->dropColumn([
                'submission_id', 'size', 'quality', 'reference_images',
                'estimate_minimum_microdollars', 'estimate_maximum_microdollars', 'retry_at',
            ]);
        });

        // Pending submissions have no representation in the original schema.
        DB::table('generations')->whereNull('pixelforge_id')->delete();

        Schema::table('generations', function (Blueprint $table) {
            $table->string('pixelforge_id', 64)->nullable(false)->change();
        });
    }
};
