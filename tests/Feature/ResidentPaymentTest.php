<?php

namespace Tests\Feature;

use App\Jobs\SendCondominiumEmail;
use App\Models\BankAccount;
use App\Models\Charge;
use App\Models\Delivery;
use App\Models\ExchangeRate;
use App\Models\FinancialPeriod;
use App\Models\PaymentSubmission;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ResidentPaymentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_payment_is_only_credited_on_review_at_the_original_rate_and_receipt_is_private(): void
    {
        Storage::fake('local');
        $property = Property::factory()->create();
        Charge::factory()->create(['property_id' => $property->id, 'principal_usd_cents' => 3200]);
        $resident = User::factory()->create(['role' => 'resident', 'permissions' => ['finance.manage'], 'property_ids' => [$property->id]]);
        $reviewer = User::factory()->create(['permissions' => ['payments.manage'], 'property_ids' => [$property->id]]);
        $other = User::factory()->create(['role' => 'resident', 'property_ids' => [Property::factory()->create()->id]]);
        $date = today()->subWeek()->toDateString();
        Http::fake(['ve.dolarapi.com/*' => Http::response(['fecha' => $date, 'promedio' => 100])]);
        $transfer = ['property_id' => $property->id, 'bank_account_id' => BankAccount::factory()->create()->id, 'paid_on' => $date,
            'amount_bs' => '4200.00', 'reference' => 'TX-123', 'rate_micros' => 1, 'amount_usd_cents' => 999999];
        $this->actingAs($resident)->getJson('/api/workspace')->assertForbidden();
        $this->postJson('/api/payment-submissions', $transfer)->assertUnprocessable()->assertJsonValidationErrors('proof');
        $this->postJson('/api/payment-submissions', $transfer + ['proof' => UploadedFile::fake()->image('captura.png')])
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonMissingPath('proof_path');
        $report = PaymentSubmission::sole();
        $proof = '/api/payment-submissions/'.$report->id.'/proof';
        $review = '/api/payment-submissions/'.$report->id.'/review';
        $this->assertDatabaseCount('payments', 0);
        $this->getJson('/api/resident')->assertOk()->assertJsonPath('properties.0.debt_usd_cents', 3200)->assertJsonCount(0, 'properties.0.credits');
        $this->get($proof)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->postJson($review, ['status' => 'approved'])->assertForbidden();
        $this->postJson('/api/payment-submissions', $transfer + ['proof' => UploadedFile::fake()->image('duplicada.jpg')])->assertUnprocessable();
        $this->assertCount(1, Storage::disk('local')->allFiles('payment-proofs'));
        $this->actingAs($other)->get($proof)->assertForbidden();
        $this->getJson('/api/resident')->assertJsonCount(0, 'submissions');
        $this->get('/documents/properties/'.$property->id)->assertForbidden();

        ExchangeRate::where('date', $date)->update(['rate_micros' => 200000000]);
        $this->actingAs($reviewer)->getJson('/api/workspace')->assertJsonPath('submissions.0.id', $report->id);
        $this->get($proof)->assertOk();
        $this->postJson($review, ['status' => 'approved'])->assertOk();
        $this->postJson($review, ['status' => 'approved'])->assertConflict();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('deliveries', 1);
        $this->assertDatabaseHas('deliveries', ['recipient' => $resident->email, 'kind' => 'payment_report']);
        $state = $this->actingAs($resident)->getJson('/api/resident')->assertJsonPath('submissions.0.status', 'approved')
            ->assertJsonPath('properties.0.debt_usd_cents', 0)->assertJsonPath('properties.0.credit_usd_cents', 1000)
            ->assertJsonPath('properties.0.credits.0.amount_usd_cents', 4200)->assertJsonPath('properties.0.credits.0.rate_micros', 100000000);
        $this->get($state->json('properties.0.statement_url'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $receipt = $state->json('properties.0.credits.0.receipt_url');
        $this->get($receipt)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($other)->get($receipt)->assertForbidden();
    }

    public function test_rejection_requires_a_reason_and_preserves_the_balance_and_evidence(): void
    {
        Storage::fake('local');
        $report = PaymentSubmission::factory()->create();
        Storage::disk('local')->put($report->proof_path, 'captura');
        $path = '/api/payment-submissions/'.$report->id.'/review';
        $outside = User::factory()->create(['permissions' => ['payments.manage']]);
        $this->actingAs($outside)->postJson($path, ['status' => 'approved'])->assertForbidden();
        $this->getJson('/api/workspace')->assertJsonCount(0, 'submissions');
        $this->get('/api/payment-submissions/'.$report->id.'/proof')->assertForbidden();
        $reviewer = User::factory()->administrator()->create();
        $this->actingAs($reviewer)->postJson($path, ['status' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($path, ['status' => 'rejected', 'reason' => 'El banco devolvió la transferencia.'])->assertOk();
        $resident = User::findOrFail($report->submitted_by);
        $this->actingAs($resident)->getJson('/api/resident')->assertJsonPath('submissions.0.reason', 'El banco devolvió la transferencia.')
            ->assertJsonPath('submissions.0.status', 'rejected')->assertJsonCount(0, 'properties.0.credits');
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('deliveries', ['recipient' => $resident->email, 'property_credit_id' => null]);
        Storage::disk('local')->assertExists($report->proof_path);
    }

    public function test_resident_assignment_and_access_to_published_advances_only(): void
    {
        $property = Property::factory()->create();
        $data = ['role' => 'resident', 'permissions' => ['finance.manage'], 'name' => 'Vecina'];
        $this->actingAs(User::factory()->administrator()->create())->postJson('/api/users', $data)->assertUnprocessable()->assertJsonValidationErrors('property_ids');
        $id = $this->postJson('/api/users', $data + ['property_ids' => [$property->id]])->assertCreated()->assertJsonCount(0, 'user.capabilities')->json('user.id');
        $period = FinancialPeriod::factory()->create(['status' => 'issued']);
        $charge = Charge::factory()->create(['property_id' => $property->id, 'financial_period_id' => $period->id]);
        $other = Charge::factory()->create(['financial_period_id' => $period->id]);
        $draft = FinancialPeriod::factory()->create(['month' => '2026-10']);
        $unpublished = Charge::factory()->create(['property_id' => $property->id, 'financial_period_id' => $draft->id]);
        $resident = User::findOrFail($id);
        $this->actingAs($resident)->getJson('/api/resident')->assertUnauthorized();
        $resident->forceFill(['activation_pending' => false, 'email' => 'vecina@example.test', 'email_verified_at' => now()])->save();
        $this->actingAs($resident)->get('/documents/charges/'.$charge->id)->assertOk();
        $this->get('/documents/charges/'.$other->id)->assertForbidden();
        $this->get('/documents/charges/'.$unpublished->id)->assertForbidden();
    }

    public function test_direct_split_payment_sends_the_residents_own_receipt_only_once(): void
    {
        config(['mail.default' => 'receipt_test', 'mail.mailers.receipt_test' => ['transport' => 'array']]);
        Queue::fake();
        $property = Property::factory()->create();
        $other = Property::factory()->create();
        $resident = User::factory()->create(['role' => 'resident', 'property_ids' => [$property->id]]);
        $date = today()->toDateString();
        $transfer = [
            'bank_account_id' => BankAccount::factory()->create()->id, 'paid_on' => $date,
            'amount_bs' => '500.00', 'rate' => '100', 'reference' => 'TX-SPLIT', 'idempotency_key' => (string) Str::uuid(),
            'splits' => [['property_id' => $property->id, 'amount_usd' => '2.00'], ['property_id' => $other->id, 'amount_usd' => '3.00']],
        ];
        $this->actingAs(User::factory()->administrator()->create())->postJson('/api/payments', $transfer)->assertCreated();
        $this->postJson('/api/payments', $transfer)->assertCreated();
        $delivery = Delivery::sole();
        $this->assertSame($resident->email, $delivery->recipient);
        (new SendCondominiumEmail($delivery->id))->handle();
        $email = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertCount(1, $email->getAttachments());
        $this->assertStringStartsWith('%PDF', $email->getAttachments()[0]->getBody());
        $this->assertStringContainsString('USD 2.00', $email->getHtmlBody());
        $this->assertStringNotContainsString($other->code, $email->getHtmlBody());
        $this->actingAs($resident)->getJson('/api/resident')->assertJsonPath('properties.0.credits.0.amount_usd_cents', 200);
    }
}
