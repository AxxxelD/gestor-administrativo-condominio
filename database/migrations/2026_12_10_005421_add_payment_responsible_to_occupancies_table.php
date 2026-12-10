<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aplica la migración.
     */
    public function up(): void
    {
        Schema::table('occupancies', function (Blueprint $table) {
            $table->boolean('payment_responsible')->default(false);
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::table('occupancies', function (Blueprint $table) {
            $table->dropColumn('payment_responsible');
        });
    }
};
