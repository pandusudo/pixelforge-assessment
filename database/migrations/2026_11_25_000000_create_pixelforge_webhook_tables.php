<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pixelforge_webhook_events', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('type', 100);
            $table->json('payload');
            $table->timestamp('received_at');
        });

        Schema::create('pixelforge_generation_states', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('status', 16);
            $table->json('snapshot');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pixelforge_generation_states');
        Schema::dropIfExists('pixelforge_webhook_events');
    }
};
