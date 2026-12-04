<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payment_submissions', function (Blueprint $table): void {
            $table->timestamp('proof_expires_at')->nullable()->index();
            $table->timestamp('proof_deleted_at')->nullable();
        });
        DB::table('payment_submissions')->whereNotNull('reviewed_at')->whereIn('status', ['approved', 'rejected'])
            ->select(['id', 'reviewed_at'])->eachById(function (object $row): void {
                DB::table('payment_submissions')->where('id', $row->id)->update([
                    'proof_expires_at' => CarbonImmutable::parse($row->reviewed_at)->addMonthsNoOverflow(3),
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payment_submissions', function (Blueprint $table): void {
            $table->dropIndex(['proof_expires_at']);
            $table->dropColumn(['proof_expires_at', 'proof_deleted_at']);
        });
    }
};
