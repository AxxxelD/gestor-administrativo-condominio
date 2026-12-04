<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('submitted_by')->constrained('users');
            $table->foreignId('property_id')->constrained();
            $table->foreignId('bank_account_id')->constrained();
            $table->date('paid_on');
            $table->string('reference', 100);
            $table->unsignedBigInteger('amount_bs_cents');
            $table->unsignedBigInteger('rate_micros');
            $table->string('rate_source');
            $table->date('rate_reference_date');
            $table->unsignedBigInteger('amount_usd_cents');
            $table->string('proof_path');
            $table->string('status')->default('pending');
            $table->text('reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('payment_id')->nullable()->unique()->constrained();
            $table->index(['property_id', 'status']);
            $table->timestamps();
        });
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->foreignId('property_credit_id')->nullable()->constrained();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('property_credit_id');
        });
        Schema::dropIfExists('payment_submissions');
    }
};
