<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_top_ups', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('purchase_id');
            $table->unsignedBigInteger('amount_quarter_nanodollars');
            $table->timestamp('created_at');
            $table->primary(['user_id', 'purchase_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_top_ups');
    }
};
