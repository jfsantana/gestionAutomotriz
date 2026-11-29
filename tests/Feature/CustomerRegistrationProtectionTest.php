<?php

namespace Tests\Feature;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Customer;
use App\Domain\Vehicles\Models\Vehicle;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CustomerRegistrationProtectionTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([[]])]
    #[TestWith([['cf-turnstile-response' => '']])]
    public function test_registration_requires_a_captcha_token(array $captcha): void
    {
        Http::preventStrayRequests();
        Notification::fake();

        $this->post(route('customer.register.store'), $this->registrationPayload() + $captcha)
            ->assertSessionHasErrors([
                'cf-turnstile-response' => 'Por favor completa la verificación de seguridad (Captcha).',
            ]);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('customers', 0);
        $this->assertGuest();
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    #[TestWith(['test-site', null])]
    #[TestWith([null, 'test-secret'])]
    #[TestWith(['1x00000000000000000000AA', '1x0000000000000000000000000000000AA'])]
    public function test_registration_rejects_missing_or_test_captcha_configuration(?string $site, ?string $secret): void
    {
        config(['services.turnstile.key' => $site, 'services.turnstile.secret' => $secret]);
        Http::preventStrayRequests();
        Notification::fake();

        $this->post(route('customer.register.store'), $this->registrationPayload() + ['cf-turnstile-response' => 'token'])
            ->assertSessionHasErrors([
                'cf-turnstile-response' => 'El registro no está disponible temporalmente. Contacta a AutoBitácora.',
            ]);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('customers', 0);
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    #[TestWith([['success' => false], 200])]
    #[TestWith([['success' => true], 503])]
    #[TestWith(['not-json', 200])]
    public function test_registration_rejects_failed_or_invalid_captcha_responses(array|string $body, int $status): void
    {
        config(['services.turnstile.key' => 'test-site', 'services.turnstile.secret' => 'test-secret']);
        Http::preventStrayRequests();
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response($body, $status),
        ]);
        Notification::fake();

        $this->post(route('customer.register.store'), $this->registrationPayload() + ['cf-turnstile-response' => 'token'])
            ->assertSessionHasErrors([
                'cf-turnstile-response' => 'La verificación de seguridad ha fallado. Intenta nuevamente.',
            ]);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('customers', 0);
        Notification::assertNothingSent();
        Http::assertSent(fn (Request $request): bool => $request['secret'] === 'test-secret' && $request['response'] === 'token');
    }

    public function test_registration_rejects_a_captcha_connection_failure_without_exposing_provider_errors(): void
    {
        config(['services.turnstile.key' => 'test-site', 'services.turnstile.secret' => 'test-secret']);
        Http::preventStrayRequests();
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::failedConnection('private-provider-error'),
        ]);
        Notification::fake();

        $this->post(route('customer.register.store'), $this->registrationPayload() + ['cf-turnstile-response' => 'token'])
            ->assertSessionHasErrors([
                'cf-turnstile-response' => 'No se pudo completar la verificación de seguridad. Intenta nuevamente más tarde.',
            ]);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('customers', 0);
        Notification::assertNothingSent();
    }

    #[TestWith(['2026-01-04 11:59:59', true, 'ACTIVE'])]
    #[TestWith(['2026-01-04 12:00:00', false, 'INCOMPLETE'])]
    #[TestWith(['2026-01-04 12:00:01', false, 'INCOMPLETE'])]
    public function test_only_expired_incomplete_registrations_are_suspended(string $time, bool $active, string $status): void
    {
        $this->travelTo(now()->parse($time));
        $user = $this->newCustomerUser();

        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();

        $this->assertSame($active, $user->fresh()->is_active);
        $this->assertSame($status, $user->fresh()->account_status);
        $this->assertModelExists($user);
        $this->assertModelExists($user->customer);
    }

    public function test_existing_and_workshop_created_accounts_have_no_registration_deadline(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 5)->setTime(12, 0));
        $user = $this->newCustomerUser(['vehicle_registration_due_at' => null]);
        $workshop = Company::create(['name' => 'Taller', 'slug' => 'taller-protection', 'status' => 'active']);
        $workshopUser = $this->newCustomerUser(['vehicle_registration_due_at' => null], ['company_id' => $workshop->id]);

        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();

        $this->assertTrue($user->fresh()->is_active);
        $this->assertTrue($workshopUser->fresh()->is_active);
        $this->assertSame('ACTIVE', $user->fresh()->account_status);
        $this->assertSame('ACTIVE', $workshopUser->fresh()->account_status);
    }

    public function test_a_customer_who_joined_a_workshop_is_not_suspended(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 5)->setTime(12, 0));
        $user = $this->newCustomerUser();
        $workshop = Company::create(['name' => 'Taller', 'slug' => 'taller-joined', 'status' => 'active']);
        $user->customer->workshopRelationships()->create(['company_id' => $workshop->id, 'started_at' => now()]);

        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();

        $this->assertTrue($user->fresh()->is_active);
        $this->assertNull($user->fresh()->vehicle_registration_due_at);
    }

    #[TestWith(['paid', '2026-01-02 12:00:00'])]
    #[TestWith(['pending', null])]
    public function test_accounts_with_payments_are_not_suspended(string $status, ?string $paidAt): void
    {
        $this->travelTo(now()->setDate(2026, 1, 5)->setTime(12, 0));
        $user = $this->newCustomerUser();
        $user->customer->payments()->create([
            'customer_type' => 'fleet_owner',
            'vehicle_count' => 1,
            'billing_cycle' => 'monthly',
            'amount' => 10,
            'currency' => 'USD',
            'status' => $status,
            'paid_at' => $paidAt,
            'pricing_breakdown' => [],
        ]);

        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();

        $this->assertTrue($user->fresh()->is_active);
        $this->assertNull($user->fresh()->vehicle_registration_due_at);
    }

    public function test_premium_customers_are_not_suspended_even_without_a_payment_record(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 5)->setTime(12, 0));
        $user = $this->newCustomerUser([], ['is_fleet_premium' => true]);

        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_registering_then_decommissioning_a_vehicle_does_not_suspend_the_account(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 3)->setTime(12, 0));
        $user = $this->newCustomerUser();

        $this->actingAs($user)->post(route('portal.vehicles.store'), [
            'plate' => 'ABC123',
            'vehicle_type' => 'carro',
            'make' => 'Toyota',
            'model' => 'Corolla',
            'current_mileage' => 100,
        ])->assertRedirect();

        $vehicle = Vehicle::query()->where('customer_id', $user->customer_id)->firstOrFail();
        $this->assertNull($user->fresh()->vehicle_registration_due_at);
        $vehicle->forceDelete();
        $this->travelTo(now()->setDate(2026, 1, 5)->setTime(12, 0));

        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();

        $this->assertTrue($user->fresh()->is_active);
    }

    #[TestWith(['portal.vehicles.index', 'GET'])]
    #[TestWith(['verification.send', 'POST'])]
    #[TestWith(['policy.show', 'GET'])]
    public function test_suspension_blocks_existing_sessions_and_password_login(string $route, string $method): void
    {
        $this->travelTo(now()->setDate(2026, 1, 5)->setTime(12, 0));
        $user = $this->newCustomerUser();
        $this->actingAs($user);

        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();

        $this->actingAs($user->fresh())->call($method, route($route))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->post(route('login'), ['username' => $user->username, 'password' => 'password'])
            ->assertSessionHasErrors([
                'username' => 'Tu cuenta fue suspendida porque no registraste tu primer vehículo dentro de 72 horas. Contacta a AutoBitácora para solicitar su reactivación.',
            ]);
        $this->assertGuest();
    }

    public function test_reactivated_accounts_are_not_suspended_again(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 5)->setTime(12, 0));
        $user = $this->newCustomerUser();
        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();
        $user->refresh()->update(['is_active' => true, 'account_status' => 'ACTIVE']);

        $this->artisan('customers:suspend-incomplete-registrations')->assertSuccessful();

        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame('ACTIVE', $user->fresh()->account_status);
    }

    public function test_verification_email_does_not_warn_existing_accounts_about_suspension(): void
    {
        $user = $this->newCustomerUser(['vehicle_registration_due_at' => null]);

        $message = (new VerifyEmail)->toMail($user);

        $this->assertCount(1, $message->outroLines);
    }

    /**
     * @return array<string, string>
     */
    private function registrationPayload(): array
    {
        return [
            'full_name' => 'Cliente Nuevo',
            'email' => 'new@example.test',
            'customer_type' => 'individual',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
        ];
    }

    /**
     * @param  array<string, mixed>  $userAttributes
     * @param  array<string, mixed>  $customerAttributes
     */
    private function newCustomerUser(array $userAttributes = [], array $customerAttributes = []): User
    {
        $customer = Customer::create($customerAttributes + [
            'full_name' => 'Cliente Nuevo',
            'email' => fake()->unique()->safeEmail(),
            'company_id' => null,
            'fleet_trial_started_at' => now(),
        ]);

        return User::factory()->create($userAttributes + [
            'role' => 'customer',
            'customer_id' => $customer->id,
            'company_id' => $customer->company_id,
            'is_active' => true,
            'account_status' => 'ACTIVE',
            'vehicle_registration_due_at' => '2026-01-04 12:00:00',
        ]);
    }
}
