<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pixelforge_generation_states', function (Blueprint $table) {
            $table->unsignedBigInteger('provider_cost_nanodollars')->nullable();
            $table->unsignedBigInteger('actual_cost_quarter_nanodollars')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pixelforge_generation_states', function (Blueprint $table) {
            $table->dropColumn(['provider_cost_nanodollars', 'actual_cost_quarter_nanodollars']);
        });
    }
};
