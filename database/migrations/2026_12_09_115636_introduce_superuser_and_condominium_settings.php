<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Aplica la migración.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('users')->where('role', 'admin')->where('manages_administrators', true)
                ->update(['role' => 'superuser', 'manages_administrators' => false]);

            if (DB::table('users')->exists() || DB::table('properties')->exists() || DB::table('settings')->exists()) {
                foreach (['condominium_name' => 'Terrazas del Atlántico · Sector C', 'rif' => 'J-29497590-9'] as $key => $value) {
                    DB::table('settings')->insertOrIgnore([
                        'key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        DB::table('users')->where('role', 'superuser')->update(['role' => 'admin', 'manages_administrators' => true]);
    }
};
