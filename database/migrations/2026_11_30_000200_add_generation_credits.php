<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('credit_grant_quarter_nanodollars')->default(20_000_000_000);
        });

        Schema::table('generations', function (Blueprint $table): void {
            $table->unsignedBigInteger('credit_reservation_quarter_nanodollars')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('generations', fn (Blueprint $table) => $table->dropColumn('credit_reservation_quarter_nanodollars'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('credit_grant_quarter_nanodollars'));
    }
};
