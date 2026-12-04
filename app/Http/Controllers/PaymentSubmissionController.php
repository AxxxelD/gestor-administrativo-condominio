<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Payment;
use App\Models\PaymentSubmission;
use App\Models\Property;
use App\Models\User;
use App\Services\ExchangeRateService;
use App\Services\FinanceService;
use App\Services\Money;
use App\Services\PaymentReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PaymentSubmissionController extends Controller
{
    public function store(Request $request, ExchangeRateService $rates): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'resident', 403);
        $data = $request->validate([
            'property_id' => ['required', 'integer'],
            'bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')->where('active', true)],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['required', 'string', 'max:100'],
            'amount_bs' => ['required', 'numeric', 'gt:0', 'max:1000000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'proof' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);
        abort_unless($user->canAccessProperty((int) $data['property_id']), 403);
        $property = Property::findOrFail($data['property_id']);
        if (! $property->active || $property->opening_date?->toDateString() > $data['paid_on']) {
            throw ValidationException::withMessages(['property_id' => 'Elige un TH activo a la fecha de la transferencia.']);
        }
        $rate = $rates->lookup($data['paid_on']);
        $amountBs = Money::parse((string) $data['amount_bs']);
        $amountUsd = Money::bsToUsd($amountBs, $rate->rate_micros);
        if ($amountUsd < 1 || $amountUsd > FinanceService::MAX_AMOUNT) {
            throw ValidationException::withMessages(['amount_bs' => 'El equivalente en dólares está fuera del rango admitido.']);
        }
        $path = $request->file('proof')->store('payment-proofs', 'local');
        abort_unless($path, 503, 'No se pudo guardar el comprobante. Intenta nuevamente.');
        try {
            $submission = DB::transaction(function () use ($user, $data, $rate, $amountBs, $amountUsd, $path): PaymentSubmission {
                $bank = BankAccount::lockForUpdate()->findOrFail($data['bank_account_id']);
                if (! $bank->active || $bank->opening_date?->toDateString() > $data['paid_on']) {
                    throw ValidationException::withMessages(['bank_account_id' => 'La cuenta debe estar activa a la fecha del pago.']);
                }
                $reference = ['bank_account_id' => $bank->id, 'paid_on' => $data['paid_on'], 'reference' => $data['reference']];
                if (Payment::where($reference)->where('status', 'posted')->exists()
                    || PaymentSubmission::where($reference)->where('submitted_by', $user->id)->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages(['reference' => 'Esta transferencia ya está registrada o en revisión.']);
                }
                $submission = PaymentSubmission::create($reference + [
                    'submitted_by' => $user->id, 'property_id' => $data['property_id'], 'proof_path' => $path,
                    'amount_bs_cents' => $amountBs, 'amount_usd_cents' => $amountUsd, 'rate_micros' => $rate->rate_micros,
                    'rate_source' => $rate->source, 'rate_reference_date' => $rate->reference_date,
                ]);
                AuditLog::record('submit_payment', $submission);

                return $submission;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json($submission, 201);
    }

    public function review(Request $request, PaymentSubmission $submission, FinanceService $finance, PaymentReportService $reports): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->allows('payments.manage') && $actor->canAccessProperty($submission->property_id), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => ['exclude_unless:status,rejected', 'required', 'string', 'min:3', 'max:500'],
        ]);
        DB::transaction(function () use ($data, $submission, $finance, $actor, $reports): void {
            $locked = PaymentSubmission::lockForUpdate()->findOrFail($submission->id);
            abort_unless($locked->status === 'pending', 409, 'Este reporte ya fue revisado. Actualiza la lista de pagos.');
            $resident = User::findOrFail($locked->submitted_by);
            $credit = null;
            if ($data['status'] === 'approved') {
                $payment = $finance->recordPayment($locked->only(['bank_account_id', 'paid_on', 'reference', 'amount_bs_cents', 'rate_micros', 'rate_source', 'rate_reference_date']) + [
                    'idempotency_key' => 'resident-submission-'.$locked->id,
                    'splits' => [['property_id' => $locked->property_id, 'amount_usd_cents' => $locked->amount_usd_cents]],
                ], $actor->id);
                $locked->payment_id = $payment->id;
                $credit = $payment->credits->sole();
            }
            $reviewedAt = now();
            $locked->fill($data + ['reviewed_by' => $actor->id, 'reviewed_at' => $reviewedAt,
                'proof_expires_at' => $reviewedAt->copy()->addMonthsNoOverflow(3)])->save();
            AuditLog::record('review_payment', $locked, $data);
            if ($credit) {
                $reports->receipt($resident->email, $credit, $actor->id);
            } else {
                $reports->send($resident->email, 'Pago rechazado · '.$locked->reference, 'La administración revisó tu transferencia del '.$locked->paid_on.'. Motivo del rechazo: '.$locked->reason, $actor->id);
            }
        }, 3);

        return response()->json(['message' => $data['status'] === 'approved' ? 'Pago aprobado. El abono y el recibo están disponibles para el residente.' : 'Pago rechazado. El residente puede consultar el motivo.']);
    }

    public function proof(Request $request, PaymentSubmission $submission): BinaryFileResponse
    {
        $user = $request->user();
        $ownsReport = $user->role === 'resident' && $user->id === $submission->submitted_by;
        abort_unless(($ownsReport || $user->allows('payments.manage')) && $user->canAccessProperty($submission->property_id), 403);
        abort_unless($submission->proof_available, 410, 'Venció el plazo de conservación de la captura.');
        $disk = Storage::disk('local');
        abort_unless($disk->exists($submission->proof_path), 404);

        return response()->file($disk->path($submission->proof_path), ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'])->setPrivate();
    }
}
