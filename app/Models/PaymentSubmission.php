<?php

namespace App\Models;

use Database\Factories\PaymentSubmissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentSubmission extends Model
{
    /** @use HasFactory<PaymentSubmissionFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['proof_path'];

    protected $appends = ['proof_available'];

    protected function casts(): array
    {
        return ['proof_expires_at' => 'datetime', 'proof_deleted_at' => 'datetime'];
    }

    public function getProofAvailableAttribute(): bool
    {
        return $this->proof_deleted_at === null && ($this->proof_expires_at === null || $this->proof_expires_at->isFuture());
    }

    protected $attributes = ['status' => 'pending'];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
