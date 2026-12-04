<?php

namespace App\Services;

use App\Jobs\SendCondominiumEmail;
use App\Models\Delivery;
use App\Models\Payment;
use App\Models\Person;
use App\Models\PropertyCredit;
use App\Models\User;

class PaymentReportService
{
    public function notifyProperties(Payment $payment, int $actorId): void
    {
        foreach ($payment->credits as $credit) {
            $occupants = $credit->property->occupancies()->whereIn('relationship', ['owner', 'tenant'])
                ->whereDate('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))->pluck('person_id');
            $emails = Person::whereIn('id', $occupants)->whereNotNull('email')->pluck('email')
                ->merge(User::where('role', 'resident')->where('active', true)->where('activation_pending', false)->whereJsonContains('property_ids', (int) $credit->property_id)->pluck('email'));
            foreach ($emails->filter()->unique(fn (string $email): string => strtolower($email)) as $email) {
                $this->receipt($email, $credit, $actorId);
            }
        }
    }

    public function receipt(string $email, PropertyCredit $credit, int $actorId): void
    {
        $payment = $credit->payment;
        $this->send($email, 'Recibo de pago · '.$credit->property->code,
            'Se acreditaron USD '.Money::format($credit->amount_usd_cents).' a '.$credit->property->code.' por la transferencia del '.$payment->paid_on->format('d/m/Y').' con referencia '.$payment->reference.'. Encontrarás el recibo adjunto.',
            $actorId, $credit);
    }

    public function send(string $email, string $subject, string $body, int $actorId, ?PropertyCredit $credit = null): void
    {
        $preview = in_array(config('mail.default'), ['log', 'array'], true);
        $delivery = Delivery::create(['recipient' => $email, 'subject' => $subject, 'body' => $body,
            'kind' => 'payment_report', 'property_credit_id' => $credit?->id, 'created_by' => $actorId, 'status' => $preview ? 'preview' : 'queued']);
        if (! $preview) {
            SendCondominiumEmail::dispatch($delivery->id)->afterCommit();
        }
    }
}
