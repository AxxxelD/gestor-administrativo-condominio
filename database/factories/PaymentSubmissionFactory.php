<?php

namespace Database\Factories;

use App\Models\BankAccount;
use App\Models\PaymentSubmission;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentSubmission>
 */
class PaymentSubmissionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'submitted_by' => fn (array $attributes): int => User::factory()->create(['role' => 'resident', 'property_ids' => [$attributes['property_id']]])->id,
            'bank_account_id' => BankAccount::factory(),
            'paid_on' => today()->toDateString(),
            'reference' => fake()->unique()->uuid(),
            'amount_bs_cents' => 100000,
            'rate_micros' => 100000000,
            'amount_usd_cents' => 1000,
            'rate_source' => 'BCV',
            'rate_reference_date' => today()->toDateString(),
            'proof_path' => 'payment-proofs/'.fake()->uuid().'.png',
        ];
    }
}
