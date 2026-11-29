<?php

namespace Tests\Feature;

use App\Domain\Billing\Models\CompanyPaymentRequest;
use App\Domain\Billing\Models\CompanySubscription;
use App\Domain\Billing\Models\CustomerPayment;
use App\Domain\Billing\Models\CustomerSubscriptionRate;
use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Customer;
use App\Domain\Maintenance\Models\MaintenanceOrder;
use App\Domain\Maintenance\Models\Service;
use App\Domain\Users\Models\PlatformPolicy;
use App\Domain\Users\Models\UserPolicyAcceptance;
use App\Domain\Vehicles\Models\Vehicle;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LocalSystemResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->detectEnvironment(fn (): string => 'local');
        $this->withSession(['_token' => 'reset-test-csrf']);
    }

    public function test_only_the_local_jsantana_superadmin_sees_the_profile_reset_option(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->get(route('local-system-reset.show'))
            ->assertOk()
            ->assertSee('Reiniciar datos de pruebas')
            ->assertSee('BORRAR DATOS DE PRUEBAS')
            ->assertSee(route('local-system-reset.store'), false);

        $other = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($other)->get(route('companies.index'))
            ->assertOk()
            ->assertDontSee('Reiniciar datos de pruebas');
    }

    public function test_guests_cannot_view_or_execute_the_reset(): void
    {
        $this->get(route('local-system-reset.show'))->assertRedirect(route('login'));
        $this->post(route('local-system-reset.store'), $this->confirmation())->assertRedirect(route('login'));
    }

    #[TestWith(['other_admin', 'super_admin', true, 'ACTIVE'])]
    #[TestWith(['jsantana', 'company_admin', true, 'ACTIVE'])]
    #[TestWith(['jsantana', 'super_admin', false, 'ACTIVE'])]
    #[TestWith(['jsantana', 'super_admin', true, 'BLOCKED'])]
    public function test_other_users_and_inactive_accounts_cannot_execute_the_reset(string $username, string $role, bool $active, string $status): void
    {
        $user = User::factory()->create(['username' => $username, 'role' => $role, 'is_active' => $active, 'account_status' => $status]);
        $company = Company::create(['name' => 'Taller protegido', 'slug' => 'taller-protegido']);

        $this->actingAs($user)->get(route('local-system-reset.show'))->assertForbidden();
        $this->post(route('local-system-reset.store'), $this->confirmation())->assertForbidden();

        $this->assertModelExists($company);
        $this->assertModelExists($user);
    }

    #[TestWith(['production'])]
    #[TestWith(['staging'])]
    #[TestWith(['testing'])]
    public function test_even_jsantana_cannot_reset_a_non_local_environment(string $environment): void
    {
        $owner = $this->owner();
        $company = Company::create(['name' => 'Taller protegido', 'slug' => 'taller-no-local']);
        app()->detectEnvironment(fn (): string => $environment);

        $this->actingAs($owner)->get(route('local-system-reset.show'))->assertForbidden();
        $this->post(route('local-system-reset.store'), $this->confirmation())->assertForbidden();

        $this->assertModelExists($company);
        $this->assertModelExists($owner);
    }

    #[TestWith([['password' => 'incorrect-password'], 'password'])]
    #[TestWith([['confirmation' => 'borrar'], 'confirmation'])]
    #[TestWith([['understand_deletion' => '0'], 'understand_deletion'])]
    public function test_reset_requires_password_exact_confirmation_and_acknowledgement(array $invalid, string $field): void
    {
        $owner = $this->owner();
        $company = Company::create(['name' => 'Taller protegido', 'slug' => 'taller-confirmacion']);

        $this->actingAs($owner)->post(route('local-system-reset.store'), array_replace($this->confirmation(), $invalid))
            ->assertSessionHasErrors($field);

        $this->assertModelExists($company);
        $this->assertModelExists($owner);
    }

    public function test_reset_deletes_operational_data_and_associated_files_but_preserves_owner_and_catalogs(): void
    {
        $disk = Storage::fake('public');
        $owner = $this->owner();
        $data = $this->operationalData($owner);
        $owner->update(['company_id' => $data['company']->id, 'customer_id' => $data['customer']->id]);
        $disk->put('vehicles/1/car.png', 'vehicle');
        $disk->put('maintenance_photos/1/work.png', 'maintenance');
        $disk->put('company_logos/workshop.png', 'logo');
        $disk->put('images/general.png', 'general');
        $migrationCount = DB::table('migrations')->count();

        $this->actingAs($owner)->post(route('local-system-reset.store'), $this->confirmation())
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        foreach ([
            'companies', 'customers', 'vehicles', 'services', 'maintenance_orders', 'maintenance_order_photos',
            'company_subscriptions', 'company_subscription_logs', 'pagos_clientes', 'company_payment_requests',
            'client_invitations', 'workshop_association_invitations', 'customer_workshop_relationships',
            'vehicle_transfers', 'password_reset_tokens', 'sessions', 'jobs', 'job_batches', 'failed_jobs',
        ] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertModelExists($owner);
        $this->assertSame('super_admin', $owner->fresh()->role);
        $this->assertSame('jsantana', $owner->fresh()->username);
        $this->assertNull($owner->fresh()->company_id);
        $this->assertNull($owner->fresh()->customer_id);
        $this->assertTrue(Hash::check('password', $owner->fresh()->password));
        $this->assertModelExists($data['plan']);
        $this->assertModelExists($data['rate']);
        $this->assertModelExists($data['policy']);
        $this->assertModelExists($data['acceptance']);
        $this->assertDatabaseCount('user_policy_acceptances', 1);
        $this->assertDatabaseCount('migrations', $migrationCount);
        $this->assertDatabaseHas('vehicle_brands', ['name' => 'Marca conservada']);
        $disk->assertMissing(['vehicles/1/car.png', 'maintenance_photos/1/work.png', 'company_logos/workshop.png']);
        $disk->assertExists('images/general.png');
        $this->assertAuthenticatedAs($owner);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_reset_preserves_database_backed_authentication_and_renews_the_session(): void
    {
        config(['session.driver' => 'database']);
        $this->withSession(['_token' => 'reset-test-csrf']);
        $owner = $this->owner();
        $this->post(route('login'), [
            'username' => $owner->username,
            'password' => 'password',
            '_token' => 'reset-test-csrf',
        ])->assertRedirect(route('dashboard'));
        $previousSessionId = session()->getId();

        $this->post(route('local-system-reset.store'), array_replace($this->confirmation(), ['_token' => session()->token()]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $newSessionId = session()->getId();
        $this->assertNotSame($previousSessionId, $newSessionId);
        $this->assertDatabaseMissing('sessions', ['id' => $previousSessionId]);
        $this->assertDatabaseHas('sessions', ['id' => $newSessionId, 'user_id' => $owner->id]);
        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $newSessionId)
            ->get(route('local-system-reset.show'))
            ->assertOk();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_database_failure_rolls_back_all_deletions_and_does_not_touch_files(): void
    {
        $disk = Storage::fake('public');
        $owner = $this->owner();
        $data = $this->operationalData($owner);
        $disk->put('vehicles/1/car.png', 'vehicle');
        Schema::create('local_reset_blocker', function (Blueprint $table): void {
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
        });
        DB::table('local_reset_blocker')->insert(['company_id' => $data['company']->id]);

        $this->actingAs($owner)->from(route('local-system-reset.show'))
            ->post(route('local-system-reset.store'), $this->confirmation())
            ->assertRedirect(route('local-system-reset.show'))
            ->assertSessionHas('error');

        $this->assertModelExists($data['company']);
        $this->assertModelExists($data['customer']);
        $this->assertDatabaseCount('maintenance_orders', 1);
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('company_payment_requests', 1);
        $this->assertDatabaseCount('users', 5);
        $disk->assertExists('vehicles/1/car.png');
        $this->assertAuthenticatedAs($owner);
    }

    #[TestWith(['../images/general.png'])]
    #[TestWith(['company_logos/../images/general.png'])]
    #[TestWith(['C:\\outside.png'])]
    public function test_files_outside_owned_upload_paths_block_the_reset(string $path): void
    {
        $disk = Storage::fake('public');
        $owner = $this->owner();
        $company = Company::create(['name' => 'Taller protegido', 'slug' => 'taller-path', 'logo_path' => $path]);
        $disk->put('images/general.png', 'general');

        $this->actingAs($owner)->post(route('local-system-reset.store'), $this->confirmation())
            ->assertSessionHasErrors('reset');

        $this->assertModelExists($company);
        $disk->assertExists('images/general.png');
    }

    public function test_file_cleanup_failure_reports_partial_reset_instead_of_success(): void
    {
        $disk = Storage::fake('public');
        $owner = $this->owner();
        $company = Company::create(['name' => 'Taller', 'slug' => 'taller-archivo', 'logo_path' => 'company_logos/logo.png']);
        $disk->put('company_logos/logo.png', 'logo');
        $failedDisk = Mockery::mock(FilesystemAdapter::class);
        $failedDisk->shouldReceive('delete')->once()->with('company_logos/logo.png')->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($failedDisk);

        $this->actingAs($owner)->post(route('local-system-reset.store'), $this->confirmation())
            ->assertRedirect(route('local-system-reset.show'))
            ->assertSessionHasErrors('reset')
            ->assertSessionMissing('success');

        $this->assertModelMissing($company);
        $this->assertModelExists($owner);
        $disk->assertExists('company_logos/logo.png');
        $this->assertAuthenticatedAs($owner);
    }

    private function owner(): User
    {
        return User::factory()->create([
            'username' => 'jsantana',
            'role' => 'super_admin',
            'is_active' => true,
            'account_status' => 'ACTIVE',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function confirmation(): array
    {
        return ['password' => 'password', 'confirmation' => 'BORRAR DATOS DE PRUEBAS', 'understand_deletion' => '1', '_token' => 'reset-test-csrf'];
    }

    /**
     * @return array{company: Company, customer: Customer, plan: SubscriptionPlan, rate: CustomerSubscriptionRate, policy: PlatformPolicy, acceptance: UserPolicyAcceptance}
     */
    private function operationalData(User $owner): array
    {
        $company = Company::create(['name' => 'Taller', 'slug' => 'taller-reset', 'logo_path' => 'company_logos/workshop.png']);
        $customer = Customer::create(['full_name' => 'Cliente', 'company_id' => $company->id]);
        $nextCustomer = Customer::create(['full_name' => 'Nuevo propietario', 'company_id' => $company->id]);
        $client = User::factory()->create(['role' => 'customer', 'company_id' => $company->id, 'customer_id' => $customer->id]);
        $admin = User::factory()->create(['role' => 'company_admin', 'company_id' => $company->id]);
        $mechanic = User::factory()->create(['role' => 'mechanic', 'company_id' => $company->id]);
        $otherSuperadmin = User::factory()->create(['role' => 'super_admin']);
        $vehicle = Vehicle::create([
            'customer_id' => $customer->id, 'company_id' => $company->id, 'plate' => 'RST001',
            'make' => 'Toyota', 'model' => 'Corolla', 'vehicle_type' => 'carro', 'photo_path' => 'vehicles/1/car.png',
        ]);
        $service = Service::create(['company_id' => $company->id, 'name' => 'Cambio de aceite', 'maintenance_type' => 'preventive']);
        $order = MaintenanceOrder::create([
            'company_id' => $company->id, 'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id,
            'service_id' => $service->id, 'mechanic_id' => $mechanic->id, 'registered_by_user_id' => $admin->id,
            'service_name_snapshot' => $service->name, 'maintenance_type' => 'preventive',
            'service_date' => today(), 'current_mileage' => 100, 'origin' => 'workshop',
        ]);
        $order->photos()->create(['file_path' => 'maintenance_photos/1/work.png']);
        $plan = SubscriptionPlan::create(['name' => 'Plan', 'slug' => 'plan-reset', 'monthly_price' => 10]);
        $subscription = CompanySubscription::create([
            'company_id' => $company->id, 'subscription_plan_id' => $plan->id,
            'status' => 'active', 'billing_cycle' => 'monthly', 'starts_at' => today(), 'created_by' => $owner->id,
        ]);
        DB::table('company_subscription_logs')->insert([
            'company_id' => $company->id, 'company_subscription_id' => $subscription->id,
            'new_status' => 'active', 'action' => 'created', 'performed_by' => $owner->id,
        ]);
        CompanyPaymentRequest::create([
            'company_id' => $company->id, 'company_subscription_id' => $subscription->id,
            'subscription_plan_id' => $plan->id, 'requested_by' => $admin->id,
            'billing_cycle' => 'monthly', 'amount' => 10, 'currency' => 'USD',
        ]);
        CustomerPayment::create([
            'customer_id' => $customer->id, 'customer_type' => 'individual', 'vehicle_count' => 1,
            'billing_cycle' => 'monthly', 'amount' => 10, 'pricing_breakdown' => [], 'confirmed_by' => $owner->id,
        ]);
        $rate = CustomerSubscriptionRate::query()->where('customer_type', 'individual')->where('vehicle_type', 'carro')->firstOrFail();
        $rate->update(['monthly_price' => 5]);
        $policy = PlatformPolicy::create([
            'version' => 'reset-1', 'title' => 'Políticas conservadas', 'content' => 'Contenido conservado',
            'effective_date' => today(), 'is_active' => true, 'created_by' => $otherSuperadmin->id,
        ]);
        $acceptance = UserPolicyAcceptance::create([
            'user_id' => $owner->id, 'platform_policy_id' => $policy->id, 'policy_version' => $policy->version, 'accepted_at' => now(),
        ]);
        UserPolicyAcceptance::create([
            'user_id' => $client->id, 'platform_policy_id' => $policy->id, 'policy_version' => $policy->version, 'accepted_at' => now(),
        ]);
        DB::table('client_invitations')->insert([
            'user_id' => $client->id, 'customer_id' => $customer->id, 'company_id' => $company->id,
            'token' => hash('sha256', 'access'), 'expires_at' => now()->addDay(), 'created_by' => $admin->id,
        ]);
        DB::table('workshop_association_invitations')->insert([
            'customer_id' => $customer->id, 'company_id' => $company->id, 'invited_by_user_id' => $owner->id,
            'token' => hash('sha256', 'association'), 'expires_at' => now()->addDay(),
        ]);
        DB::table('customer_workshop_relationships')->insert([
            'customer_id' => $customer->id, 'company_id' => $company->id, 'started_at' => now(),
        ]);
        Schema::create('vehicle_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('previous_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('new_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
        });
        DB::table('vehicle_transfers')->insert([
            'vehicle_id' => $vehicle->id, 'company_id' => $company->id, 'previous_customer_id' => $customer->id,
            'new_customer_id' => $nextCustomer->id, 'requested_by' => $admin->id,
        ]);
        DB::table('password_reset_tokens')->insert(['email' => $client->email, 'token' => 'reset-token']);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $client->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);
        DB::table('job_batches')->insert([
            'id' => 'old-batch', 'name' => 'Old batch', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0,
            'failed_job_ids' => '[]', 'created_at' => time(),
        ]);
        DB::table('failed_jobs')->insert(['uuid' => 'old-failure', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'Test failure']);
        DB::table('vehicle_brands')->insert(['name' => 'Marca conservada', 'vehicle_type' => 'carro']);
        $order->delete();
        $vehicle->delete();
        $company->delete();

        return compact('company', 'customer', 'plan', 'rate', 'policy', 'acceptance');
    }
}
