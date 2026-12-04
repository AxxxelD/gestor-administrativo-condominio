<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
            $table->string('role', 20)->default('assistant')->change();
            $table->boolean('manages_administrators')->default(false);
            $table->boolean('activation_pending')->default(false);
            $table->char('invitation_hash', 64)->nullable()->unique();
            $table->timestamp('invitation_expires_at')->nullable();
        });
        DB::table('users')->where('role', 'superuser')->update(['role' => 'admin', 'manages_administrators' => true]);
        DB::table('users')->where('role', 'user')->update(['role' => 'assistant']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('users')->where('activation_pending', true)->exists()) {
            throw new RuntimeException('Resuelve las invitaciones pendientes antes de revertir esta migración.');
        }
        DB::table('users')->where('manages_administrators', true)->update(['role' => 'superuser']);
        DB::table('users')->where('role', 'assistant')->update(['role' => 'user']);
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
            $table->string('role', 20)->default('user')->change();
            $table->dropUnique(['invitation_hash']);
            $table->dropColumn(['manages_administrators', 'activation_pending', 'invitation_hash', 'invitation_expires_at']);
        });
    }
};
