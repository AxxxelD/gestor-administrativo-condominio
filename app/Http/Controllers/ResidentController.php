<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Charge;
use App\Models\PaymentSubmission;
use App\Models\Property;
use App\Models\PropertyCredit;
use App\Models\Setting;
use App\Services\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class ResidentController extends Controller
{
    public function __invoke(Request $request, FinanceService $finance): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'resident', 403);
        $ids = $user->property_ids ?? [];
        $properties = Property::whereIn('id', $ids)->orderBy('code')->get()->map(function (Property $property) use ($finance): array {
            $state = $finance->propertyStatement($property);
            $state['charges']->load('period:id,month,status');

            return $property->only(['id', 'code', 'active']) + Arr::only($state, ['debt_usd_cents', 'credit_usd_cents']) + [
                'statement_url' => route('documents.statement', $property, false),
                'charges' => $state['charges']->map(fn (Charge $charge): array => $charge->only(['id', 'description', 'charged_on', 'outstanding_usd_cents', 'paid_usd_cents']) + [
                    'month' => $charge->period?->month,
                    'amount_usd_cents' => $charge->principal_usd_cents + $charge->reserve_usd_cents,
                    'document_url' => $charge->period?->status === 'issued' ? route('documents.charge', $charge, false) : null,
                ])->reverse()->values(),
                'credits' => $state['credits']->map(fn (PropertyCredit $credit): array => $credit->only(['id', 'amount_usd_cents', 'credited_on']) + [
                    'reference' => $credit->payment?->reference,
                    'rate_micros' => $credit->payment?->rate_micros,
                    'receipt_url' => $credit->payment_id ? route('documents.receipt', $credit, false) : null,
                ])->reverse()->values(),
            ];
        });

        return response()->json([
            'properties' => $properties,
            'banks' => BankAccount::where('active', true)->orderBy('name')->get(['id', 'name']),
            'settings' => Arr::only(Setting::values(), ['condominium_name', 'bank_instructions']),
            'submissions' => PaymentSubmission::where('submitted_by', $user->id)->whereIn('property_id', $ids)->with('payment:id,status')->latest('id')->get(),
        ]);
    }
}
