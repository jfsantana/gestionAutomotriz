<?php

namespace Tests\Feature;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Customer;
use App\Models\User;
use App\Rules\VenezuelanMobilePhone;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class WhatsAppPhoneVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://graph.facebook.com/v25.0/123456/messages';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.whatsapp' => [
            'phone_number_id' => '123456',
            'token' => 'fake-whatsapp-token',
            'api_version' => 'v25.0',
            'authentication_template' => 'customer_auth_code',
            'language' => 'es',
        ]]);
    }

    public function test_sends_authentication_template_with_both_code_components_and_stores_only_a_hash(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = $this->portalCustomer();
        $codes = [];
        $this->captureSentCodes($codes);

        $this->actingAs($user)->post(route('portal.whatsapp.send'), [
            'phone' => '+58 (422) 765-4321', 'consent' => '1',
        ])->assertRedirect(route('portal.whatsapp.show'))->assertSessionHas('success');

        $code = $codes[0];
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/D', $code);
        $customer = $user->customer->fresh();
        $this->assertSame('584227654321', $customer->phone);
        $this->assertSame('584227654321', $customer->whatsapp_otp_phone);
        $this->assertTrue(Hash::check($code, $customer->whatsapp_otp_hash));
        $this->assertNotSame($code, $customer->whatsapp_otp_hash);
        $this->assertArrayNotHasKey('whatsapp_otp_hash', $customer->toArray());
        $this->assertNull($customer->whatsapp_phone_verified_at);
        $this->assertFalse($customer->hasVerifiedWhatsAppPhone());
        $this->assertSame(300, (int) now()->diffInSeconds($customer->whatsapp_otp_expires_at));
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::ENDPOINT
            && $request->hasHeader('Authorization', 'Bearer fake-whatsapp-token')
            && $request->data() === [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => '584227654321',
                'type' => 'template',
                'template' => [
                    'name' => 'customer_auth_code',
                    'language' => ['code' => 'es'],
                    'components' => [
                        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
                    ],
                ],
            ]);
    }

    public function test_confirms_a_leading_zero_code_before_expiry_consumes_it_and_rejects_replay(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $this->travel(299)->seconds();

        $this->actingAs($user)->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertRedirect(route('portal.whatsapp.show'))->assertSessionHas('success');

        $customer->refresh();
        $this->assertTrue($customer->hasVerifiedWhatsAppPhone());
        $this->assertSame('584121234567', $customer->whatsapp_verified_phone);
        $this->assertNotNull($customer->whatsapp_phone_verified_at);
        $this->assertNull($customer->whatsapp_otp_hash);
        $this->assertNull($customer->whatsapp_otp_phone);
        $this->assertNull($customer->whatsapp_otp_expires_at);
        $this->assertSame(0, $customer->whatsapp_otp_attempts);
        $verifiedAt = $customer->whatsapp_phone_verified_at->toDateTimeString();

        $this->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHasErrors(['code' => 'Solicita un nuevo código de verificación.']);
        $this->assertSame($verifiedAt, $customer->fresh()->whatsapp_phone_verified_at->toDateTimeString());
        $this->get(route('portal.whatsapp.show'))->assertOk()->assertSee('WhatsApp verificado:');
        Http::assertNothingSent();
    }

    #[TestWith([300])]
    #[TestWith([301])]
    public function test_rejects_and_clears_a_code_at_or_after_its_five_minute_expiration(int $seconds): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $this->travel($seconds)->seconds();

        $this->actingAs($user)->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHasErrors(['code' => 'El código venció. Solicita uno nuevo.']);

        $customer->refresh();
        $this->assertNull($customer->whatsapp_otp_hash);
        $this->assertNull($customer->whatsapp_phone_verified_at);
        Http::assertNothingSent();
    }

    public function test_failed_attempts_persist_stop_at_five_and_do_not_flash_the_code_into_the_session(): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $this->actingAs($user);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->post(route('portal.whatsapp.verify'), ['code' => '999999'])
                ->assertSessionHasErrors(['code' => 'El código no es correcto.'])
                ->assertSessionMissing('_old_input.code');
            $this->assertSame($attempt, $customer->fresh()->whatsapp_otp_attempts);
        }
        $this->post(route('portal.whatsapp.verify'), ['code' => '999999'])
            ->assertSessionHasErrors(['code' => 'Alcanzaste el límite de cinco intentos. Solicita un nuevo código.']);
        $this->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHasErrors(['code' => 'Alcanzaste el límite de cinco intentos. Solicita un nuevo código.']);

        $this->assertSame(5, $customer->fresh()->whatsapp_otp_attempts);
        $this->assertNull($customer->fresh()->whatsapp_phone_verified_at);
        Http::assertNothingSent();
    }

    public function test_invalid_code_format_does_not_consume_an_attempt_or_flash_the_code(): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);

        $this->actingAs($user)->post(route('portal.whatsapp.verify'), ['code' => '12345'])
            ->assertSessionHasErrors(['code' => 'Introduce los seis dígitos del código recibido.'])
            ->assertSessionMissing('_old_input.code');

        $this->assertSame(0, $customer->fresh()->whatsapp_otp_attempts);
        Http::assertNothingSent();
    }

    public function test_resending_at_sixty_seconds_replaces_the_previous_code_and_resets_attempts(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $customer->forceFill(['whatsapp_otp_attempts' => 5])->save();
        $codes = [];
        $this->captureSentCodes($codes);
        $this->actingAs($user);
        $this->travel(59)->seconds();

        $this->post(route('portal.whatsapp.send'), ['phone' => '04121234567', 'consent' => '1'])
            ->assertSessionHasErrors(['whatsapp' => 'Espera 60 segundos entre solicitudes de código.']);
        Http::assertNothingSent();
        $this->travel(1)->seconds();
        $this->post(route('portal.whatsapp.send'), ['phone' => '04121234567', 'consent' => '1'])
            ->assertRedirect(route('portal.whatsapp.show'))->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame(0, $customer->whatsapp_otp_attempts);
        $this->assertNotSame('012345', $codes[0]);
        $this->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHasErrors(['code' => 'El código no es correcto.']);
        $this->post(route('portal.whatsapp.verify'), ['code' => $codes[0]])
            ->assertRedirect(route('portal.whatsapp.show'))->assertSessionHas('success');
        $this->assertTrue($customer->fresh()->hasVerifiedWhatsAppPhone());
        Http::assertSentCount(1);
    }

    public function test_phone_change_clears_pending_code_without_bypassing_resend_cooldown(): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $sentAt = $customer->whatsapp_otp_sent_at->toDateTimeString();

        $this->actingAs($user)->put(route('portal.account.update'), [
            'name' => 'Cliente Actualizado', 'phone' => '04221234567',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('584221234567', $customer->phone);
        $this->assertNull($customer->whatsapp_otp_hash);
        $this->assertSame($sentAt, $customer->whatsapp_otp_sent_at->toDateTimeString());
        $this->post(route('portal.whatsapp.send'), ['phone' => '04221234567', 'consent' => '1'])
            ->assertSessionHasErrors(['whatsapp' => 'Espera 60 segundos entre solicitudes de código.']);
        $this->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHasErrors(['code' => 'Solicita un nuevo código de verificación.']);
        Http::assertNothingSent();
    }

    #[TestWith(['04221234567', '584221234567'])]
    #[TestWith(['', null])]
    public function test_formatting_changes_preserve_proof_but_changing_or_removing_the_number_invalidates_it(string $phone, ?string $expected): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $this->actingAs($user)->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHas('success');

        $this->put(route('portal.account.update'), ['name' => $user->name, 'phone' => '+58 (412) 123-4567'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($customer->fresh()->hasVerifiedWhatsAppPhone());

        $this->put(route('portal.account.update'), ['name' => $user->name, 'phone' => $phone])
            ->assertSessionHasNoErrors();
        $customer->refresh();
        $this->assertSame($expected, $customer->phone);
        $this->assertNull($customer->whatsapp_phone_verified_at);
        $this->assertNull($customer->whatsapp_verified_phone);
        $this->assertFalse($customer->hasVerifiedWhatsAppPhone());
        Http::assertNothingSent();
    }

    public function test_an_already_verified_number_does_not_trigger_another_api_request(): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $this->actingAs($user)->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHas('success');

        $this->post(route('portal.whatsapp.send'), ['phone' => '+58 (412) 123-4567', 'consent' => '1'])
            ->assertSessionHasErrors(['phone' => 'Este teléfono ya está verificado.']);

        $this->assertTrue($customer->fresh()->hasVerifiedWhatsAppPhone());
        $this->assertNull($customer->fresh()->whatsapp_otp_hash);
        Http::assertNothingSent();
    }

    public function test_a_bulk_phone_change_cannot_reuse_an_old_verification(): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $this->actingAs($user)->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHas('success');

        Customer::query()->whereKey($customer->id)->update(['phone' => '584221234567']);

        $this->assertFalse($customer->fresh()->hasVerifiedWhatsAppPhone());
        Http::assertNothingSent();
    }

    public function test_a_pending_code_is_bound_to_the_phone_even_when_an_update_bypasses_model_events(): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        Customer::query()->whereKey($customer->id)->update(['phone' => '584221234567']);

        $this->actingAs($user)->post(route('portal.whatsapp.verify'), ['code' => '012345'])
            ->assertSessionHasErrors(['code' => 'El teléfono cambió. Solicita un código para el número actual.']);

        $this->assertNull($customer->fresh()->whatsapp_phone_verified_at);
        $this->assertNull($customer->fresh()->whatsapp_otp_hash);
        Http::assertNothingSent();
    }

    #[TestWith([400, ['error' => ['code' => 132001, 'message' => 'private provider response']], 132001])]
    #[TestWith([500, ['error' => ['code' => 1]], 1])]
    #[TestWith([200, ['messages' => []], null])]
    #[TestWith([200, 'not JSON', null])]
    #[TestWith([200, ['messages' => [['id' => true]]], null])]
    public function test_provider_rejection_or_malformed_response_preserves_the_old_phone_and_challenge(int $status, array|string $body, ?int $errorCode): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $hash = $customer->whatsapp_otp_hash;
        $this->travel(60)->seconds();
        Http::fake([self::ENDPOINT => Http::response($body, $status)]);
        Log::spy();

        $this->actingAs($user)->post(route('portal.whatsapp.send'), ['phone' => '04221234567', 'consent' => '1'])
            ->assertSessionHasErrors(['whatsapp' => 'WhatsApp no confirmó el envío del código. Intenta más tarde o contacta al administrador.']);

        $customer->refresh();
        $this->assertSame('584121234567', $customer->phone);
        $this->assertSame($hash, $customer->whatsapp_otp_hash);
        $this->assertNull($customer->whatsapp_phone_verified_at);
        Http::assertSentCount(1);
        Log::shouldHaveReceived('error')->once()->with('WhatsApp rechazó o no confirmó el envío del OTP.', [
            'status' => $status, 'provider_error_code' => $errorCode,
        ]);
    }

    public function test_connection_failure_is_explicit_and_does_not_save_a_code_or_expose_exception_details(): void
    {
        $user = $this->portalCustomer();
        Http::fake([self::ENDPOINT => Http::failedConnection()]);
        Log::spy();

        $this->actingAs($user)->post(route('portal.whatsapp.send'), ['phone' => '04221234567', 'consent' => '1'])
            ->assertSessionHasErrors(['whatsapp' => 'No se pudo contactar con WhatsApp. Intenta nuevamente más tarde.']);

        $customer = $user->customer->fresh();
        $this->assertSame('584121234567', $customer->phone);
        $this->assertNull($customer->whatsapp_otp_hash);
        $this->assertNull($customer->whatsapp_phone_verified_at);
        Log::shouldHaveReceived('error')->once()->with('No se pudo conectar con WhatsApp para enviar el OTP.', [
            'exception_class' => ConnectionException::class,
        ]);
    }

    #[TestWith(['authentication_template', null])]
    #[TestWith(['authentication_template', 'hello_world'])]
    #[TestWith(['token', null])]
    #[TestWith(['api_version', 'https://example.test'])]
    #[TestWith(['phone_number_id', 'invalid/id'])]
    public function test_missing_or_invalid_configuration_disables_sending_without_blocking_the_account(string $key, ?string $value): void
    {
        $user = $this->portalCustomer();
        config(['services.whatsapp.'.$key => $value]);

        $this->actingAs($user)->get(route('portal.whatsapp.show'))
            ->assertOk()->assertSee('El envío está pendiente de configuración');
        $this->get(route('portal.account'))->assertOk()->assertSee('WhatsApp sin verificar');
        $this->post(route('portal.whatsapp.send'), ['phone' => '04121234567', 'consent' => '1'])
            ->assertSessionHasErrors(['whatsapp' => 'La verificación de WhatsApp aún no está configurada. Contacta al administrador.']);

        $this->assertNull($user->customer->fresh()->whatsapp_otp_hash);
        Http::assertNothingSent();
    }

    public function test_send_requires_a_valid_venezuelan_number_and_explicit_consent_before_calling_meta(): void
    {
        $user = $this->portalCustomer();
        $this->actingAs($user);

        $this->post(route('portal.whatsapp.send'), ['phone' => '04101234567', 'consent' => '1'])
            ->assertSessionHasErrors(['phone' => VenezuelanMobilePhone::MESSAGE]);
        $this->post(route('portal.whatsapp.send'), ['phone' => '04121234567'])
            ->assertSessionHasErrors(['consent' => 'Autoriza el envío del código de verificación por WhatsApp.']);

        $this->assertNull($user->customer->fresh()->whatsapp_otp_hash);
        Http::assertNothingSent();
    }

    public function test_account_update_rejects_an_invalid_phone_without_changing_personal_data(): void
    {
        $user = $this->portalCustomer();

        $this->actingAs($user)->put(route('portal.account.update'), ['name' => 'No debe guardarse', 'phone' => '04101234567'])
            ->assertSessionHasErrors(['phone' => VenezuelanMobilePhone::MESSAGE]);

        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertSame('584121234567', $user->customer->fresh()->phone);
        Http::assertNothingSent();
    }

    public function test_verification_always_uses_the_authenticated_customer_and_ignores_supplied_customer_ids(): void
    {
        $this->freezeTime();
        $owner = $this->portalCustomer();
        $other = $this->portalCustomer();
        $otherCustomer = $this->pendingOtp($other);
        $codes = [];
        $this->captureSentCodes($codes);

        $this->actingAs($owner)->post(route('portal.whatsapp.verify'), [
            'code' => '012345', 'customer_id' => $other->customer_id,
        ])->assertSessionHasErrors(['code' => 'Solicita un nuevo código de verificación.']);
        $this->assertSame(0, $otherCustomer->fresh()->whatsapp_otp_attempts);
        $this->assertNull($otherCustomer->fresh()->whatsapp_phone_verified_at);

        $this->post(route('portal.whatsapp.send'), [
            'phone' => '04221234567', 'consent' => '1', 'customer_id' => $other->customer_id,
        ])->assertRedirect(route('portal.whatsapp.show'))->assertSessionHas('success');
        $this->assertSame('584221234567', $owner->customer->fresh()->phone);
        $this->assertSame('584121234567', $otherCustomer->fresh()->phone);
        $this->assertTrue(Hash::check('012345', $otherCustomer->fresh()->whatsapp_otp_hash));
        Http::assertSentCount(1);
    }

    public function test_send_and_verify_rate_limits_have_independent_account_counters(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = $this->portalCustomer();
        $customer = $this->pendingOtp($user);
        $codes = [];
        $this->captureSentCodes($codes);
        $this->actingAs($user);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('portal.whatsapp.verify'), ['code' => '999999'])
                ->assertSessionHasErrors('code');
        }

        for ($send = 0; $send < 3; $send++) {
            $this->travel(60)->seconds();
            $this->post(route('portal.whatsapp.send'), ['phone' => '04121234567', 'consent' => '1'])
                ->assertRedirect(route('portal.whatsapp.show'))->assertSessionHas('success');
        }
        $hash = $customer->fresh()->whatsapp_otp_hash;
        $this->travel(60)->seconds();
        $this->post(route('portal.whatsapp.send'), ['phone' => '04121234567', 'consent' => '1'])
            ->assertTooManyRequests();

        $this->assertSame($hash, $customer->fresh()->whatsapp_otp_hash);
        $this->post(route('portal.whatsapp.verify'), ['code' => $codes[2]])
            ->assertRedirect(route('portal.whatsapp.show'))->assertSessionHas('success');
        Http::assertSentCount(3);
    }

    public function test_confirmation_is_rate_limited_even_without_a_pending_challenge(): void
    {
        $this->freezeTime();
        $user = $this->portalCustomer();
        $this->actingAs($user);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post(route('portal.whatsapp.verify'), ['code' => '012345'])
                ->assertSessionHasErrors('code');
        }
        $this->post(route('portal.whatsapp.verify'), ['code' => '012345'])->assertTooManyRequests();
        $this->assertNull($user->customer->fresh()->whatsapp_phone_verified_at);
        Http::assertNothingSent();
    }

    public function test_only_active_customer_accounts_with_a_customer_record_can_verify(): void
    {
        $customer = $this->portalCustomer()->customer;
        foreach (['super_admin', 'company_admin', 'mechanic'] as $role) {
            $user = User::factory()->make(['role' => $role, 'customer_id' => $customer->id, 'is_active' => true, 'account_status' => 'ACTIVE']);
            $this->assertFalse(Gate::forUser($user)->allows('verify-whatsapp-phone'));
        }
        foreach ([['is_active' => false], ['account_status' => 'INCOMPLETE'], ['customer_id' => null]] as $attributes) {
            $user = User::factory()->make(array_merge([
                'role' => 'customer', 'customer_id' => $customer->id, 'is_active' => true, 'account_status' => 'ACTIVE',
            ], $attributes));
            $this->assertFalse(Gate::forUser($user)->allows('verify-whatsapp-phone'));
        }

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true, 'account_status' => 'ACTIVE']);
        $this->actingAs($superAdmin)->get(route('portal.whatsapp.show'))->assertForbidden();
        $this->post(route('portal.whatsapp.send'), ['phone' => '04121234567', 'consent' => '1'])->assertForbidden();
        $this->post(route('portal.whatsapp.verify'), ['code' => '012345'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_guests_and_email_unverified_registrations_cannot_request_phone_verification(): void
    {
        $this->get(route('portal.whatsapp.show'))->assertRedirect(route('login'));
        $this->post(route('portal.whatsapp.send'), ['phone' => '04121234567', 'consent' => '1'])->assertRedirect(route('login'));
        $this->post(route('portal.whatsapp.verify'), ['code' => '012345'])->assertRedirect(route('login'));
        $user = $this->portalCustomer();
        $user->forceFill(['email_verified_at' => null, 'email_verification_required' => true])->save();

        $this->actingAs($user)->post(route('portal.whatsapp.send'), ['phone' => '04121234567', 'consent' => '1'])
            ->assertRedirect(route('verification.notice'));

        $this->assertNull($user->customer->fresh()->whatsapp_otp_hash);
        Http::assertNothingSent();
    }

    public function test_workshop_customers_and_legacy_accounts_can_use_the_portal_and_verify_their_phone(): void
    {
        $this->freezeTime();
        $company = Company::create(['name' => 'Taller OTP', 'slug' => 'taller-otp', 'status' => 'active']);
        $user = $this->portalCustomer($company);
        $user->customer->update(['phone' => '809-555-1111']);
        $codes = [];
        $this->captureSentCodes($codes);

        $this->actingAs($user)->get(route('portal.account'))
            ->assertOk()->assertSee('Verifica tu teléfono para habilitar WhatsApp.');
        $this->get(route('portal.whatsapp.show'))->assertOk()->assertSee('Solicitar código');
        $this->post(route('portal.whatsapp.send'), ['phone' => '04221234567', 'consent' => '1'])
            ->assertRedirect(route('portal.whatsapp.show'))->assertSessionHas('success');
        $this->post(route('portal.whatsapp.verify'), ['code' => $codes[0]])->assertSessionHas('success');

        $this->assertTrue($user->customer->fresh()->hasVerifiedWhatsAppPhone());
        Http::assertSentCount(1);
    }

    private function portalCustomer(?Company $company = null): User
    {
        $customer = Customer::create([
            'company_id' => $company?->id,
            'full_name' => 'Cliente WhatsApp',
            'email' => fake()->unique()->safeEmail(),
            'phone' => '04121234567',
            'customer_type' => 'individual',
        ]);

        return User::factory()->create([
            'role' => 'customer', 'customer_id' => $customer->id, 'company_id' => $company?->id,
            'email' => $customer->email, 'is_active' => true, 'account_status' => 'ACTIVE',
        ]);
    }

    private function pendingOtp(User $user): Customer
    {
        $customer = $user->customer;
        $customer->forceFill([
            'whatsapp_otp_phone' => '584121234567',
            'whatsapp_otp_hash' => Hash::make('012345'),
            'whatsapp_otp_expires_at' => now()->addMinutes(5),
            'whatsapp_otp_sent_at' => now(),
            'whatsapp_otp_attempts' => 0,
        ])->save();

        return $customer;
    }

    /**
     * @param  list<string>  $codes
     */
    private function captureSentCodes(array &$codes): void
    {
        Http::fake([self::ENDPOINT => function (Request $request) use (&$codes): PromiseInterface {
            $codes[] = $request['template']['components'][0]['parameters'][0]['text'];

            return Http::response(['messages' => [['id' => 'wamid.fake']]]);
        }]);
    }
}
