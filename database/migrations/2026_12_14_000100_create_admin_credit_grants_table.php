<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_credit_grants', function (Blueprint $table): void {
            $table->uuid('request_id')->primary();
            // Preserve credit history and daily limit usage after an account is deleted.
            $table->unsignedBigInteger('admin_user_id');
            $table->unsignedBigInteger('recipient_user_id');
            $table->unsignedBigInteger('amount_quarter_nanodollars');
            $table->string('reason', 250);
            $table->timestamp('created_at');
            $table->index(['admin_user_id', 'created_at']);
            $table->index(['recipient_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_credit_grants');
    }
};
