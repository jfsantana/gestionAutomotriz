<?php

namespace Tests\Feature;

use App\Domain\Billing\Models\CompanySubscription;
use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Customer;
use App\Domain\Users\Models\ClientInvitation;
use App\Domain\Users\Models\PlatformPolicy;
use App\Domain\Users\Models\UserPolicyAcceptance;
use App\Domain\Vehicles\Models\Vehicle;
use App\Mail\ClientPortalInvitationMail;
use App\Models\User;
use Database\Seeders\PlatformPolicySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ClientPortalCompleteFlowTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $adminCompany;

    protected Customer $customer;

    protected Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlatformPolicySeeder::class);
        $activePolicy = PlatformPolicy::activePolicy();

        $this->company = Company::create([
            'name' => 'Taller AutoService Premium',
            'slug' => 'taller-autoservice-premium',
            'status' => 'active',
        ]);

        $this->adminCompany = User::create([
            'name' => 'Admin Taller',
            'username' => 'admin_service',
            'email' => 'admin@service.do',
            'password' => 'secret123',
            'role' => 'company_admin',
            'company_id' => $this->company->id,
            'is_active' => true,
        ]);

        if ($activePolicy) {
            UserPolicyAcceptance::create([
                'user_id' => $this->adminCompany->id,
                'platform_policy_id' => $activePolicy->id,
                'policy_version' => $activePolicy->version,
                'accepted_at' => now(),
            ]);
        }

        $this->customer = Customer::create([
            'company_id' => $this->company->id,
            'full_name' => 'Juan Propietario',
            'email' => 'juan.propietario@gmail.com',
            'phone' => '809-555-7788',
            'fleet_trial_started_at' => now(),
        ]);

        $this->vehicle = Vehicle::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'plate' => 'A123999',
            'make' => 'Mazda',
            'model' => 'CX-5',
            'year' => 2022,
            'current_mileage' => 25000,
        ]);
    }

    /**
     * Valida que el taller pueda enviar la invitación por correo al cliente.
     */
    public function test_workshop_admin_can_send_portal_invitation_to_customer(): void
    {
        Mail::fake();
        $this->enableWorkshopSubscription();

        $response = $this->actingAs($this->adminCompany)->post("/customers/{$this->customer->id}/invite");

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('client_invitations', [
            'customer_id' => $this->customer->id,
            'company_id' => $this->company->id,
        ]);

        $this->assertDatabaseHas('users', [
            'email' => 'juan.propietario@gmail.com',
            'role' => 'customer',
            'account_status' => 'INVITED',
            'is_active' => 0,
        ]);

        Mail::assertSent(ClientPortalInvitationMail::class, function ($mail) {
            return $mail->hasTo('juan.propietario@gmail.com');
        });
    }

    #[TestWith(['ACTIVE', true])]
    #[TestWith(['BLOCKED', false])]
    #[TestWith(['DEACTIVATED', false])]
    public function test_workshop_cannot_reinvite_established_accounts_after_changing_contact_email(string $status, bool $active): void
    {
        Mail::fake();
        $this->enableWorkshopSubscription();
        $user = $this->createInvitedUser();
        $user->update(['account_status' => $status, 'is_active' => $active, 'activated_at' => now()]);
        $originalPassword = $user->password;

        $this->actingAs($this->adminCompany)->put(route('customers.update', $this->customer), [
            'full_name' => $this->customer->full_name,
            'customer_type' => 'individual',
            'email' => 'another-owner@example.com',
        ])->assertSessionHasNoErrors();

        $this->post(route('customers.invite', $this->customer))->assertSessionHasErrors('email');

        $this->assertDatabaseCount('client_invitations', 0);
        $this->assertSame('juan.propietario@gmail.com', $user->fresh()->email);
        $this->assertSame($originalPassword, $user->fresh()->password);
        Mail::assertNothingSent();
    }

    public function test_pending_account_invitation_cannot_be_redirected_to_a_changed_contact_email(): void
    {
        Mail::fake();
        $this->enableWorkshopSubscription();
        $user = $this->createInvitedUser();
        $this->customer->update(['email' => 'another-owner@example.com']);

        $this->actingAs($this->adminCompany)
            ->post(route('customers.invite', $this->customer))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('client_invitations', 0);
        $this->assertSame('juan.propietario@gmail.com', $user->fresh()->email);
        $this->assertFalse($user->fresh()->is_active);
        Mail::assertNothingSent();
    }

    public function test_active_account_cannot_be_reinvited_even_when_contact_email_matches(): void
    {
        Mail::fake();
        $this->enableWorkshopSubscription();
        $user = $this->createInvitedUser();
        $user->update(['is_active' => true, 'account_status' => 'ACTIVE']);

        $this->actingAs($this->adminCompany)
            ->post(route('customers.invite', $this->customer))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('client_invitations', 0);
        Mail::assertNothingSent();
    }

    public function test_pending_account_can_be_reinvited_and_previous_token_is_rejected(): void
    {
        Mail::fake();
        $this->enableWorkshopSubscription();
        $user = $this->createInvitedUser();
        $invitation = $this->createInvitation($user);

        $this->actingAs($this->adminCompany)
            ->post(route('customers.invite', $this->customer))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertModelMissing($invitation);
        $this->assertDatabaseCount('client_invitations', 1);
        $this->assertSame($user->id, ClientInvitation::sole()->user_id);
        Mail::assertSent(ClientPortalInvitationMail::class, fn ($mail): bool => $mail->hasTo($user->email));
        $this->post(route('logout'));
        $this->post('/portal/activate/security-regression-token', [
            'password' => 'NewPassword2026',
            'password_confirmation' => 'NewPassword2026',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertFalse($user->fresh()->is_active);
    }

    #[TestWith(['ACTIVE', true, false])]
    #[TestWith(['INVITED', true, false])]
    #[TestWith(['BLOCKED', false, false])]
    #[TestWith(['DEACTIVATED', false, false])]
    #[TestWith(['INVITED', false, true])]
    public function test_activation_token_cannot_reset_an_account_that_is_not_pending(string $status, bool $active, bool $previouslyActivated): void
    {
        $user = $this->createInvitedUser();
        $invitation = $this->createInvitation($user);
        $user->update([
            'account_status' => $status,
            'is_active' => $active,
            'activated_at' => $previouslyActivated ? now() : null,
        ]);

        $this->assertInvalidActivation($user, $invitation);
    }

    public function test_activation_token_is_rejected_when_customer_email_no_longer_matches_account(): void
    {
        $user = $this->createInvitedUser();
        $invitation = $this->createInvitation($user);
        $this->customer->update(['email' => 'another-owner@example.com']);

        $this->assertInvalidActivation($user, $invitation);
    }

    #[TestWith(['expired'])]
    #[TestWith(['used'])]
    public function test_expired_or_used_activation_tokens_do_not_change_pending_accounts(string $state): void
    {
        $user = $this->createInvitedUser();
        $invitation = $this->createInvitation($user);
        $invitation->update($state === 'expired'
            ? ['expires_at' => now()->subMinute()]
            : ['used_at' => now()]);
        $originalUsedAt = $invitation->fresh()->getRawOriginal('used_at');
        $originalUser = $user->fresh()->getAttributes();

        $this->post('/portal/activate/security-regression-token', [
            'password' => 'NewPassword2026',
            'password_confirmation' => 'NewPassword2026',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertSame($originalUser, $user->fresh()->getAttributes());
        $this->assertSame($originalUsedAt, $invitation->fresh()->getRawOriginal('used_at'));
    }

    #[TestWith(['role'])]
    #[TestWith(['customer_id'])]
    #[TestWith(['company_id'])]
    public function test_activation_rejects_an_account_no_longer_matching_invitation_ownership(string $attribute): void
    {
        $user = $this->createInvitedUser();
        $invitation = $this->createInvitation($user);
        $user->update([$attribute => $attribute === 'role' ? 'mechanic' : null]);

        $this->assertInvalidActivation($user, $invitation);
    }

    private function assertInvalidActivation(User $user, ClientInvitation $invitation): void
    {
        $original = $user->fresh()->getAttributes();

        $this->get('/portal/activate/security-regression-token')
            ->assertOk()->assertViewIs('portal.auth.expired_token');
        $this->post('/portal/activate/security-regression-token', [
            'password' => 'NewPassword2026',
            'password_confirmation' => 'NewPassword2026',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertSame($original, $user->fresh()->getAttributes());
        $this->assertNull($invitation->fresh()->used_at);
    }

    private function createInvitedUser(): User
    {
        return User::factory()->unverified()->create([
            'role' => 'customer',
            'customer_id' => $this->customer->id,
            'company_id' => $this->company->id,
            'email' => $this->customer->email,
            'is_active' => false,
            'account_status' => 'INVITED',
            'activated_at' => null,
        ]);
    }

    private function createInvitation(User $user): ClientInvitation
    {
        $this->freezeTime();

        return ClientInvitation::create([
            'user_id' => $user->id,
            'customer_id' => $this->customer->id,
            'company_id' => $this->company->id,
            'token' => hash('sha256', 'security-regression-token'),
            'expires_at' => now()->addHours(48),
        ]);
    }

    private function enableWorkshopSubscription(): void
    {
        $plan = SubscriptionPlan::create([
            'name' => 'Plan de invitaciones',
            'slug' => 'invitation-test',
            'monthly_price' => 50,
        ]);
        CompanySubscription::create([
            'company_id' => $this->company->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'starts_at' => today(),
            'ends_at' => today()->addMonth(),
        ]);
    }

    /**
     * Valida que el cliente cree su contraseña, active su cuenta y entre al portal.
     */
    public function test_customer_can_activate_account_via_token(): void
    {
        $this->customer->update(['fleet_trial_started_at' => null]);

        $user = User::create([
            'name' => 'Juan Propietario',
            'username' => 'juan_prop',
            'email' => 'juan.propietario@gmail.com',
            'password' => 'temp-pass',
            'role' => 'customer',
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'is_active' => false,
            'account_status' => 'INVITED',
        ]);

        $plainToken = 'token_secreto_valido_123456';
        $hashedToken = hash('sha256', $plainToken);

        ClientInvitation::create([
            'user_id' => $user->id,
            'customer_id' => $this->customer->id,
            'company_id' => $this->company->id,
            'token' => $hashedToken,
            'expires_at' => now()->addHours(48),
        ]);

        // Ver pantalla de activación
        $responseShow = $this->get("/portal/activate/{$plainToken}");
        $responseShow->assertStatus(200);
        $responseShow->assertSee('Activar Cuenta de Cliente');

        // Enviar nueva contraseña
        $responseActivate = $this->post("/portal/activate/{$plainToken}", [
            'password' => 'MiClaveSegura2026',
            'password_confirmation' => 'MiClaveSegura2026',
        ]);

        $responseActivate->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->assertEquals('ACTIVE', $user->fresh()->account_status);
        $this->assertTrue($user->fresh()->is_active);
        $this->assertNotNull($user->fresh()->activated_at);
        $this->assertNotNull($this->customer->fresh()->fleet_trial_started_at);
    }

    /**
     * Valida que el cliente pueda registrar un mantenimiento personal diferenciado.
     */
    public function test_customer_can_register_personal_maintenance_order(): void
    {
        $user = User::create([
            'name' => 'Juan Propietario',
            'username' => 'juan_prop',
            'email' => 'juan.propietario@gmail.com',
            'password' => 'secret',
            'role' => 'customer',
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'is_active' => true,
            'account_status' => 'ACTIVE',
        ]);

        $activePolicy = PlatformPolicy::activePolicy();
        if ($activePolicy) {
            UserPolicyAcceptance::create([
                'user_id' => $user->id,
                'platform_policy_id' => $activePolicy->id,
                'policy_version' => $activePolicy->version,
                'accepted_at' => now(),
            ]);
        }

        $payload = [
            'vehicle_id' => $this->vehicle->id,
            'service_name_snapshot' => 'Cambio de Aceite sintético propio',
            'maintenance_type' => 'preventive',
            'service_date' => now()->toDateString(),
            'current_mileage' => 26000,
            'cost' => 3200.00,
            'customer_notes' => 'Compré los repuestos y los instalé yo mismo.',
        ];

        $response = $this->actingAs($user)->post('/portal/maintenance/create-personal', $payload);

        $response->assertRedirect(route('portal.maintenance.index'));

        $this->assertDatabaseHas('maintenance_orders', [
            'vehicle_id' => $this->vehicle->id,
            'customer_id' => $this->customer->id,
            'origin' => 'customer',
            'is_verified' => 0,
            'service_name_snapshot' => 'Cambio de Aceite sintético propio',
        ]);

        $this->assertEquals(26000, $this->vehicle->fresh()->current_mileage);
    }

    /**
     * Valida que el cliente NO pueda acceder al panel ni módulos administrativos del taller.
     */
    public function test_customer_cannot_access_workshop_administrative_modules(): void
    {
        $user = User::create([
            'name' => 'Juan Propietario',
            'username' => 'juan_prop',
            'email' => 'juan.propietario@gmail.com',
            'password' => 'secret',
            'role' => 'customer',
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'is_active' => true,
            'account_status' => 'ACTIVE',
        ]);

        $activePolicy = PlatformPolicy::activePolicy();
        if ($activePolicy) {
            UserPolicyAcceptance::create([
                'user_id' => $user->id,
                'platform_policy_id' => $activePolicy->id,
                'policy_version' => $activePolicy->version,
                'accepted_at' => now(),
            ]);
        }

        $responseDashboard = $this->actingAs($user)->get('/dashboard');
        $responseDashboard->assertStatus(403);

        $responseStaff = $this->actingAs($user)->get('/staff');
        $responseStaff->assertStatus(403);

        $responseCompanies = $this->actingAs($user)->get('/companies');
        $responseCompanies->assertStatus(403);
    }

    public function test_customer_dashboard_links_to_informational_site_in_a_new_tab(): void
    {
        $user = $this->createPortalCustomerUser();

        $this->actingAs($user)->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee('Conoce AutoBitácora')
            ->assertSee('href="'.asset('web/').'" target="_blank" rel="noopener noreferrer"', false);
    }

    public function test_non_premium_customer_sees_only_three_vehicles_and_hidden_count(): void
    {
        $user = $this->createPortalCustomerUser();
        $this->createAdditionalVehicles(4);

        $response = $this->actingAs($user)->get(route('portal.vehicles.index'));

        $response->assertOk()
            ->assertViewHas('vehicles', fn ($vehicles): bool => $vehicles->count() === 3)
            ->assertViewHas('hidden_vehicles_count', 2)
            ->assertSee('PORTAL4')
            ->assertDontSee('A123999')
            ->assertSee('Tienes 2 vehículos adicionales registrados por el taller.')
            ->assertSee('Actualiza al plan Propietario de Flota para gestionar toda tu plantilla.')
            ->assertSee('Desbloquear Todos los vehículos')
            ->assertSee('href="https://nfcvzla.venecode.com/jsantana/"', false);
        $this->assertSame(5, $this->customer->vehicles()->count());
    }

    public function test_customer_cannot_open_a_vehicle_outside_the_three_visible_during_trial(): void
    {
        $user = $this->createPortalCustomerUser();
        $this->createAdditionalVehicles(3);

        $this->actingAs($user)
            ->get(route('portal.vehicles.show', $this->vehicle))
            ->assertNotFound();
    }

    public function test_premium_customer_sees_all_vehicles_without_hidden_vehicles(): void
    {
        $this->customer->update(['is_fleet_premium' => true]);
        $user = $this->createPortalCustomerUser();
        $this->createAdditionalVehicles(4);

        $response = $this->actingAs($user)->get(route('portal.vehicles.index'));

        $response->assertOk()
            ->assertViewHas('vehicles', fn ($vehicles): bool => $vehicles->count() === 5)
            ->assertViewHas('hidden_vehicles_count', 0)
            ->assertDontSee('Desbloquear Todos los vehículos')
            ->assertDontSee('Vehículos adicionales bloqueados');
    }

    public function test_expired_premium_customer_sees_only_three_vehicles_and_the_upgrade_card(): void
    {
        $this->customer->update([
            'is_fleet_premium' => true,
            'vehicle_limit' => null,
            'fleet_expires_at' => now()->subMinute(),
        ]);
        $user = $this->createPortalCustomerUser();
        $this->createAdditionalVehicles(4);

        $response = $this->actingAs($user)->get(route('portal.vehicles.index'));

        $response->assertOk()
            ->assertViewHas('vehicles', fn ($vehicles): bool => $vehicles->count() === 3)
            ->assertViewHas('hidden_vehicles_count', 2)
            ->assertSee('Tienes 2 vehículos adicionales registrados por el taller.')
            ->assertSee('Desbloquear Todos los vehículos');
    }

    public function test_customer_with_expired_trial_sees_no_vehicles_but_can_still_request_access(): void
    {
        $user = $this->createPortalCustomerUser();
        $this->customer->update(['fleet_trial_started_at' => now()->subMonths(2)->subMinute()]);

        $response = $this->actingAs($user)->get(route('portal.vehicles.index'));

        $response->assertOk()
            ->assertViewHas('vehicles', fn ($vehicles): bool => $vehicles->isEmpty())
            ->assertViewHas('hidden_vehicles_count', 1)
            ->assertSee('Tu período gratuito terminó.')
            ->assertSee('Registrar solicitud de pago')
            ->assertSee('habilitar al suscribirte');
    }

    public function test_customer_with_expired_trial_cannot_open_vehicle_or_maintenance_pages(): void
    {
        $user = $this->createPortalCustomerUser();
        $this->customer->update(['fleet_trial_started_at' => now()->subMonths(2)->subMinute()]);

        $this->actingAs($user)
            ->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.vehicles.index'));
        $this->get(route('portal.vehicles.show', $this->vehicle))
            ->assertRedirect(route('portal.vehicles.index'));
        $this->get(route('portal.maintenance.index'))
            ->assertRedirect(route('portal.vehicles.index'));
        $this->get(route('portal.maintenance.create'))
            ->assertRedirect(route('portal.vehicles.index'));
        $this->post(route('portal.maintenance.store'), [
            'vehicle_id' => $this->vehicle->id,
            'service_name_snapshot' => 'Cambio de aceite',
            'maintenance_type' => 'preventive',
            'service_date' => now()->toDateString(),
            'current_mileage' => 100,
        ])->assertRedirect(route('portal.vehicles.index'));
        $this->assertDatabaseCount('maintenance_orders', 0);
    }

    /**
     * Valida que el cliente pueda dar de baja un vehículo de su cuenta.
     */
    public function test_customer_can_decommission_their_vehicle(): void
    {
        $user = User::create([
            'name' => 'Juan Propietario',
            'username' => 'juan_prop',
            'email' => 'juan.propietario@gmail.com',
            'password' => 'secret',
            'role' => 'customer',
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'is_active' => true,
            'account_status' => 'ACTIVE',
        ]);

        $activePolicy = PlatformPolicy::activePolicy();
        if ($activePolicy) {
            UserPolicyAcceptance::create([
                'user_id' => $user->id,
                'platform_policy_id' => $activePolicy->id,
                'policy_version' => $activePolicy->version,
                'accepted_at' => now(),
            ]);
        }

        $response = $this->actingAs($user)->post("/portal/vehicles/{$this->vehicle->id}/decommission");

        $response->assertRedirect(route('portal.vehicles.index'));
        // La baja elimina definitivamente el vehículo para liberar la placa para un nuevo registro
        $this->assertDatabaseMissing('vehicles', ['id' => $this->vehicle->id]);
    }

    private function createPortalCustomerUser(): User
    {
        $this->customer->update(['fleet_trial_started_at' => now()]);

        $user = User::create([
            'name' => 'Juan Propietario',
            'username' => 'juan_prop',
            'email' => 'juan.propietario@gmail.com',
            'password' => 'secret',
            'role' => 'customer',
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'is_active' => true,
            'account_status' => 'ACTIVE',
        ]);

        $activePolicy = PlatformPolicy::activePolicy();
        if ($activePolicy) {
            UserPolicyAcceptance::create([
                'user_id' => $user->id,
                'platform_policy_id' => $activePolicy->id,
                'policy_version' => $activePolicy->version,
                'accepted_at' => now(),
            ]);
        }

        return $user;
    }

    private function createAdditionalVehicles(int $count): void
    {
        for ($index = 1; $index <= $count; $index++) {
            Vehicle::create([
                'customer_id' => $this->customer->id,
                'plate' => "PORTAL{$index}",
                'make' => 'Toyota',
                'model' => 'Corolla',
            ]);
        }
    }
}
