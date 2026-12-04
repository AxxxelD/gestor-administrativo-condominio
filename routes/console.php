<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Models\PaymentSubmission;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('payments:prune-proofs', function (): int {
    $disk = Storage::disk('local');
    $failed = 0;
    $expired = PaymentSubmission::whereIn('status', ['approved', 'rejected'])->whereNull('proof_deleted_at')->where('proof_expires_at', '<=', now());
    foreach ($expired->lazyById() as $submission) {
        if (! $disk->delete($submission->proof_path)) {
            $this->error('No se pudo retirar la captura del reporte '.$submission->id);
            $failed++;
            continue;
        }
        $submission->update(['proof_deleted_at' => now()]);
    }

    return $failed ? 1 : 0;
})->purpose('Retirar las capturas tres meses después de la decisión del pago');

Schedule::command('payments:prune-proofs')->everyFiveMinutes()->withoutOverlapping(15);
