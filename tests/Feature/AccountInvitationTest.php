<?php

namespace Tests\Feature;

use App\Models\PaymentSubmission;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountInvitationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_resident_selects_email_and_only_mailbox_holder_can_activate_bound_account(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $admin = User::factory()->administrator()->create();
        $property = Property::factory()->create();
        $invite = $this->actingAs($admin)->postJson('/api/users', ['name' => 'Residente', 'role' => 'resident', 'property_ids' => [$property->id]])
            ->assertCreated()->assertJsonMissingPath('user.invitation_hash');
        $resident = User::findOrFail($invite->json('user.id'));
        parse_str(parse_url($invite->json('invitation_url'), PHP_URL_FRAGMENT), $fragment);
        $this->assertNull($resident->email);
        $this->assertSame(hash('sha256', $fragment['invitacion']), $resident->invitation_hash);
        $this->postJson('/api/logout');
        $claim = ['invitation' => $fragment['invitacion'], 'email' => 'vecina@example.test', 'role' => 'admin', 'property_ids' => []];
        $this->postJson('/api/access/claim', $claim)->assertOk();
        $this->postJson('/api/access/claim', $claim)->assertUnprocessable();
        $resident->refresh();
        $this->assertTrue($resident->activation_pending);
        $notification = Notification::sent($resident, ResetPassword::class)->sole();
        $this->assertStringContainsString('/acceso#token=', $notification->toMail($resident)->actionUrl);
        $credentials = ['email' => $resident->email, 'token' => $notification->token, 'password' => 'Mi-clave-privada', 'password_confirmation' => 'Mi-clave-privada'];
        $this->postJson('/api/access/password', [...$credentials, 'token' => str_repeat('a', 64)])->assertUnprocessable();
        $this->postJson('/api/access/password', $credentials)->assertOk();
        $this->postJson('/api/access/password', $credentials)->assertUnprocessable();
        $this->postJson('/api/login', $credentials)->assertOk()->assertJsonPath('user.role', 'resident')->assertJsonPath('user.property_ids', [$property->id]);
        $this->assertNotNull($resident->refresh()->email_verified_at);
        $this->actingAs($admin)->postJson('/api/users/'.$resident->id.'/invite')->assertConflict();
        $this->putJson('/api/users/'.$resident->id, ['name' => $resident->name, 'email' => 'otra@example.test'])->assertUnprocessable();
    }

    public function test_resident_invitation_can_be_rotated_expires_and_survives_unavailable_mail(): void
    {
        $admin = User::factory()->administrator()->create();
        $data = ['name' => 'Vecino', 'role' => 'resident', 'property_ids' => [Property::factory()->create()->id]];
        $this->actingAs($admin)->postJson('/api/users', $data + ['email' => 'admin@example.test'])->assertUnprocessable();
        $invite = $this->postJson('/api/users', $data)->assertCreated();
        $renewed = $this->postJson('/api/users/'.$invite->json('user.id').'/invite')->assertOk();
        parse_str(parse_url($invite->json('invitation_url'), PHP_URL_FRAGMENT), $old);
        parse_str(parse_url($renewed->json('invitation_url'), PHP_URL_FRAGMENT), $fresh);
        $body = ['email' => 'vecino@example.test', 'invitation' => $fresh['invitacion']];
        $this->postJson('/api/access/claim', [...$body, 'invitation' => $old['invitacion']])->assertUnprocessable();
        config(['mail.default' => 'failover']);
        $this->postJson('/api/access/claim', $body)->assertServiceUnavailable();
        $this->assertDatabaseHas('users', ['invitation_hash' => hash('sha256', $fresh['invitacion']), 'email' => null]);
        $this->travel(73)->hours();
        $this->postJson('/api/access/claim', $body)->assertUnprocessable();
    }

    public function test_assistant_receives_private_activation_and_can_recover_after_expiration(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $data = ['name' => 'Auxiliar', 'role' => 'assistant', 'email' => 'asistente@example.test'];
        $this->actingAs(User::factory()->administrator()->create())->postJson('/api/users', $data + ['password' => 'Elegida-por-otro'])->assertUnprocessable();
        $invite = $this->postJson('/api/users', $data)->assertCreated()->assertJsonMissingPath('invitation_url');
        $assistant = User::findOrFail($invite->json('user.id'));
        $first = Notification::sent($assistant, ResetPassword::class)->sole();
        $this->postJson('/api/logout');
        $this->travel(61)->minutes();
        $body = ['email' => $assistant->email, 'token' => $first->token, 'password' => 'Solo-mi-asistente', 'password_confirmation' => 'Solo-mi-asistente'];
        $this->postJson('/api/access/password', $body)->assertUnprocessable();
        $this->postJson('/api/access/recover', ['email' => $assistant->email])->assertOk();
        $last = Notification::sent($assistant, ResetPassword::class)->last();
        $this->postJson('/api/access/password', [...$body, 'token' => $last->token])->assertOk();
        $this->assertTrue(Hash::check($body['password'], $assistant->refresh()->password));
    }

    public function test_only_reviewed_expired_proofs_are_retired_and_financial_history_survives(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 1, 31)->setTime(12, 0));
        $reviewed = PaymentSubmission::factory()->create();
        $pending = PaymentSubmission::factory()->create();
        foreach ([$reviewed, $pending] as $report) {
            Storage::disk('local')->put($report->proof_path, 'captura');
        }
        $this->actingAs(User::factory()->administrator()->create())->postJson('/api/payment-submissions/'.$reviewed->id.'/review',
            ['status' => 'rejected', 'reason' => 'Cuenta incorrecta'])->assertOk();
        $this->travelTo(now()->setDate(2026, 4, 30)->setTime(11, 59));
        $this->artisan('payments:prune-proofs')->assertSuccessful();
        Storage::disk('local')->assertExists($reviewed->proof_path);
        $this->travel(1)->minute();
        $this->get('/api/payment-submissions/'.$reviewed->id.'/proof')->assertStatus(410);
        $this->artisan('payments:prune-proofs')->assertSuccessful();
        $this->artisan('payments:prune-proofs')->assertSuccessful();
        Storage::disk('local')->assertMissing($reviewed->proof_path);
        Storage::disk('local')->assertExists($pending->proof_path);
        $this->assertDatabaseHas('payment_submissions', ['id' => $reviewed->id, 'reason' => 'Cuenta incorrecta', 'amount_usd_cents' => $reviewed->amount_usd_cents]);
        $this->assertFalse($reviewed->refresh()->proof_available);
        $this->assertNotNull($reviewed->proof_deleted_at);
    }
}
