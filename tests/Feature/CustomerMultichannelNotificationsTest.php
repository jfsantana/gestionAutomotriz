<?php

namespace Tests\Feature;

use App\Domain\Billing\Models\SubscriptionPlan;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Customer;
use App\Domain\Vehicles\Models\Vehicle;
use App\Jobs\SendCustomerNotification;
use App\Mail\CustomerEventMail;
use App\Models\User;
use App\Services\CustomerNotificationService;
use App\Services\Notifications\AccountChanged;
use App\Services\Notifications\MaintenanceCreated;
use App\Services\Notifications\MaintenanceReminder;
use App\Services\Notifications\MetaParameterSanitizer;
use App\Services\Notifications\NotificationRecipient;
use App\Services\Notifications\SubscriptionExpiring;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class CustomerMultichannelNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://graph.facebook.com/v25.0/123456/messages';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.token' => 'fake-private-token',
            'services.whatsapp.api_version' => 'v25.0',
            'services.whatsapp.notification_language' => 'es_MX',
            'services.whatsapp.templates' => [
                'account_changed' => 'account_tpl',
                'maintenance_created' => 'created_tpl',
                'maintenance_reminder' => 'reminder_tpl',
                'subscription_expiring' => 'subscription_tpl',
            ],
        ]);
    }

    #[TestWith(["  Ana\r\n\t  Pérez   ", 'Ana Pérez'])]
    #[TestWith([" \r\n\t ", 'N/A'])]
    #[TestWith([null, 'N/A'])]
    #[TestWith([0, '0'])]
    public function test_meta_parameters_are_nonempty_single_line_strings(mixed $input, string $expected): void
    {
        $this->assertSame($expected, MetaParameterSanitizer::clean($input));
    }

    public function test_meta_sanitization_accepts_stringable_values(): void
    {
        $value = new class implements \Stringable
        {
            public function __toString(): string
            {
                return " Ana\t Pérez\n ";
            }
        };

        $this->assertSame('Ana Pérez', MetaParameterSanitizer::clean($value));
    }

    public function test_account_email_renders_html_and_plain_text_without_executing_customer_content(): void
    {
        $mail = (new AccountChanged('Ana', 'Actualización <script>alert(1)</script>', '29/11/2026 14:30'))->mail();

        $mail->assertSeeInHtml('Ana')->assertSeeInHtml('29/11/2026 14:30')
            ->assertDontSeeInHtml('<script>', false);
        $mail->assertSeeInText('Ana')->assertSeeInText('29/11/2026 14:30')
            ->assertSeeInText(route('dashboard'));
    }

    public function test_unverified_customer_gets_only_email_on_an_independent_database_queue(): void
    {
        $user = $this->customerUser(false);
        Queue::fake([SendCustomerNotification::class]);
        Log::spy();

        app(CustomerNotificationService::class)->send(
            new AccountChanged('Ana', 'Cambio de perfil', '29/11/2026'),
            NotificationRecipient::fromCustomer($user->customer),
        );

        Queue::assertPushedOn('notifications-email', SendCustomerNotification::class,
            fn ($job) => $job->connection === 'database' && $job->channel === 'email');
        Queue::assertPushed(SendCustomerNotification::class, 1);
        Http::assertNothingSent();
        Log::shouldNotHaveReceived('error');
    }

    public function test_both_channel_jobs_are_persisted_even_when_the_default_queue_is_synchronous(): void
    {
        $user = $this->customerUser();
        Mail::fake();
        config(['queue.default' => 'sync']);

        app(CustomerNotificationService::class)->send(
            new AccountChanged('Ana', 'Cambio de perfil', '29/11/2026'),
            NotificationRecipient::fromCustomer($user->customer),
        );

        $jobs = DB::table('jobs')->get();
        $this->assertCount(2, $jobs);
        $this->assertEqualsCanonicalizing(['notifications-email', 'notifications-whatsapp'], $jobs->pluck('queue')->all());
        foreach ($jobs as $job) {
            $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(SendCustomerNotification::class, $payload['data']['commandName']);
            $this->assertStringNotContainsString('fake-private-token', $job->payload);
        }
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    #[TestWith(['account', 'account_tpl', ['Ana Pérez', 'Cambio de placa', '29/11/2026 14:30']])]
    #[TestWith(['created', 'created_tpl', ['Ana Pérez', 'Toyota Corolla (ABC123)', 'Cambio de aceite', '29/11/2026']])]
    #[TestWith(['reminder', 'reminder_tpl', ['Ana Pérez', 'Toyota Corolla (ABC123)', 'Cambio de aceite', '15.000 km']])]
    #[TestWith(['subscription', 'subscription_tpl', ['Ana Pérez', 'Plan Premium', '02/12/2026']])]
    public function test_exact_template_mapping_parameter_order_and_eight_second_timeout(string $kind, string $template, array $expected): void
    {
        $this->freezeTime();
        $user = $this->customerUser();
        $name = " Ana\n Pérez ";
        $event = match ($kind) {
            'account' => new AccountChanged($name, " Cambio\t de placa ", '29/11/2026 14:30'),
            'created' => new MaintenanceCreated(1, $name, 'Toyota Corolla (ABC123)', 'Cambio de aceite', '29/11/2026'),
            'reminder' => new MaintenanceReminder(1, $name, 'Toyota Corolla (ABC123)', 'Cambio de aceite', '15.000 km'),
            'subscription' => new SubscriptionExpiring('customer:1:expiry', $name, 'Plan Premium', '02/12/2026'),
        };
        Http::fake([self::ENDPOINT => function (Request $request, array $options) {
            $this->assertSame(8, $options['timeout']);
            $this->assertFalse($options['allow_redirects']);

            return Http::response(['messages' => [['id' => 'wamid.fake']]]);
        }]);

        app(CustomerNotificationService::class)->deliver($event, NotificationRecipient::fromCustomer($user->customer), 'whatsapp');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer fake-private-token')
            && $request->data() === [
                'messaging_product' => 'whatsapp', 'to' => '584121234567', 'type' => 'template',
                'template' => [
                    'name' => $template, 'language' => ['code' => 'es_MX'],
                    'components' => [['type' => 'body', 'parameters' => array_map(
                        fn (string $text) => ['type' => 'text', 'text' => $text], $expected,
                    )]],
                ],
            ]);
    }

    public function test_phone_change_resets_proof_before_profile_notification_and_does_not_enqueue_whatsapp(): void
    {
        $user = $this->customerUser();
        Queue::fake([SendCustomerNotification::class]);

        $this->actingAs($user)->put(route('portal.account.update'), ['name' => 'Nombre cambiado', 'phone' => '04221234567'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $customer = $user->customer->fresh();
        $this->assertNull($customer->whatsapp_phone_verified_at);
        $this->assertNull($customer->whatsapp_verified_phone);
        Queue::assertPushed(SendCustomerNotification::class, fn ($job) => $job->event instanceof AccountChanged
            && $job->channel === 'email' && $job->recipient->verifiedPhone === null);
        Queue::assertPushed(SendCustomerNotification::class, 1);
        Http::assertNothingSent();
    }

    public function test_phone_change_after_queueing_silently_cancels_the_old_whatsapp_destination(): void
    {
        $user = $this->customerUser();
        $recipient = NotificationRecipient::fromCustomer($user->customer);
        Queue::fake([SendCustomerNotification::class]);
        Log::spy();
        $user->customer->update(['phone' => '04221234567']);

        app(CustomerNotificationService::class)->deliver(
            new AccountChanged('Ana', 'Cambio', '29/11/2026'), $recipient, 'whatsapp',
        );

        Http::assertNothingSent();
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('info');
    }

    public function test_meta_failure_does_not_prevent_email_and_logs_no_provider_payload_or_secrets(): void
    {
        $user = $this->customerUser();
        Queue::fake([SendCustomerNotification::class]);
        Mail::fake();
        Log::spy();
        Http::fake([self::ENDPOINT => Http::response([
            'error' => ['code' => 132001, 'message' => 'fake-private-token Authorization 584121234567'],
        ], 400)]);
        $service = app(CustomerNotificationService::class);
        $service->send(new AccountChanged('Ana', 'Cambio', '29/11/2026'), NotificationRecipient::fromCustomer($user->customer));

        $jobs = Queue::pushed(SendCustomerNotification::class);
        $jobs->firstWhere('channel', 'whatsapp')->handle($service);
        $jobs->firstWhere('channel', 'email')->handle($service);

        Queue::assertPushedOn('notifications-whatsapp', SendCustomerNotification::class);
        Queue::assertPushedOn('notifications-email', SendCustomerNotification::class);
        Mail::assertSent(CustomerEventMail::class, 1);
        Http::assertSentCount(1);
        Log::shouldHaveReceived('error')->once()->with('Customer notification', [
            'event' => 'account_changed', 'user_id' => $user->id, 'channel' => 'whatsapp',
            'status' => 'error', 'error_code' => 132001,
        ]);
        Log::shouldHaveReceived('info')->once()->with('Customer notification', [
            'event' => 'account_changed', 'user_id' => $user->id, 'channel' => 'email', 'status' => 'success',
        ]);
    }

    public function test_smtp_failure_does_not_prevent_whatsapp(): void
    {
        $user = $this->customerUser();
        Queue::fake([SendCustomerNotification::class]);
        Http::fake([self::ENDPOINT => Http::response(['messages' => [['id' => 'wamid.fake']]])]);
        Log::spy();
        $pending = Mockery::mock(PendingMail::class);
        Mail::shouldReceive('to')->once()->andReturn($pending);
        $pending->shouldReceive('cc')->once()->andReturnSelf();
        $pending->shouldReceive('send')->once()->andThrow(new TransportException('private SMTP details'));
        $service = app(CustomerNotificationService::class);
        $service->send(new AccountChanged('Ana', 'Cambio', '29/11/2026'), NotificationRecipient::fromCustomer($user->customer));

        foreach (Queue::pushed(SendCustomerNotification::class) as $job) {
            $job->handle($service);
        }

        Http::assertSentCount(1);
        Log::shouldHaveReceived('error')->once()->with('Customer notification', [
            'event' => 'account_changed', 'user_id' => $user->id, 'channel' => 'email',
            'status' => 'error', 'error_code' => 'delivery_failed',
        ]);
        Log::shouldHaveReceived('info')->once()->with('Customer notification', [
            'event' => 'account_changed', 'user_id' => $user->id, 'channel' => 'whatsapp', 'status' => 'success',
        ]);
    }

    public function test_queue_failure_does_not_rollback_the_profile_or_prevent_the_other_channel(): void
    {
        $user = $this->customerUser();
        Log::spy();
        $accepted = [];
        Bus::shouldReceive('dispatch')->twice()->andReturnUsing(function (SendCustomerNotification $job) use (&$accepted) {
            if ($job->channel === 'email') {
                throw new RuntimeException('queue unavailable');
            }
            $accepted[] = $job;

            return 1;
        });

        $this->actingAs($user)->put(route('portal.account.update'), ['name' => 'Nombre guardado', 'phone' => '04121234567'])
            ->assertSessionHas('success')->assertSessionHasNoErrors();

        $this->assertSame('Nombre guardado', $user->customer->fresh()->full_name);
        $this->assertCount(1, $accepted);
        $this->assertSame('whatsapp', $accepted[0]->channel);
        Log::shouldHaveReceived('error')->once();
        Http::assertNothingSent();
    }

    public function test_rollback_discards_notifications_and_commit_enqueues_them_after_the_operation(): void
    {
        $user = $this->customerUser();
        Queue::fake([SendCustomerNotification::class]);
        DB::beginTransaction();
        $user->customer->update(['full_name' => 'Debe revertirse']);
        Queue::assertNothingPushed();
        DB::rollBack();
        Queue::assertNothingPushed();
        $this->assertSame('Ana Pérez', $user->customer->fresh()->full_name);

        DB::beginTransaction();
        $user->customer->fresh()->update(['full_name' => 'Nombre confirmado']);
        Queue::assertNothingPushed();
        DB::commit();

        Queue::assertPushed(SendCustomerNotification::class, 2);
        $this->assertSame('Nombre confirmado', $user->customer->fresh()->full_name);
    }

    public function test_vehicle_create_update_and_force_delete_each_notify_once_with_a_snapshot(): void
    {
        $user = $this->customerUser();
        Queue::fake([SendCustomerNotification::class]);

        $vehicle = Vehicle::create([
            'customer_id' => $user->customer_id, 'plate' => 'ABC123',
            'make' => 'Toyota', 'model' => 'Corolla', 'current_mileage' => 1000,
        ]);
        $vehicle->update(['model' => 'Corolla X']);
        $vehicle->forceDelete();

        Queue::assertPushed(SendCustomerNotification::class, 6);
        Queue::assertPushed(SendCustomerNotification::class, fn ($job) => $job->event instanceof AccountChanged
            && $job->event->change === 'Vehículo eliminado: Toyota Corolla X (ABC123)');
        $this->assertDatabaseMissing('vehicles', ['id' => $vehicle->id]);
    }

    public function test_soft_delete_and_restoration_each_notify_once(): void
    {
        $user = $this->customerUser();
        $vehicle = Vehicle::create([
            'customer_id' => $user->customer_id, 'plate' => 'ABC123', 'make' => 'Toyota', 'model' => 'Corolla',
        ]);
        Queue::fake([SendCustomerNotification::class]);

        $vehicle->delete();
        $this->assertSoftDeleted($vehicle);
        $vehicle->restore();

        Queue::assertPushed(SendCustomerNotification::class, 4);
        Queue::assertPushed(SendCustomerNotification::class, fn ($job) => $job->event instanceof AccountChanged
            && $job->event->change === 'Vehículo reactivado: Toyota Corolla (ABC123)');
        $this->assertNotSoftDeleted($vehicle);
    }

    public function test_adding_portal_access_does_not_bypass_daily_deduplication(): void
    {
        $this->freezeTime();
        $customer = Customer::create(['full_name' => 'Ana', 'email' => 'ana@example.test']);
        Queue::fake([SendCustomerNotification::class]);
        $service = app(CustomerNotificationService::class);
        $event = new SubscriptionExpiring('customer:'.$customer->id.':end', 'Ana', 'Plan', '02/12/2026');
        $service->send($event, NotificationRecipient::fromCustomer($customer));
        User::factory()->create(['role' => 'customer', 'customer_id' => $customer->id, 'email' => $customer->email]);

        $service->send($event, NotificationRecipient::fromCustomer($customer->fresh()));

        Queue::assertPushed(SendCustomerNotification::class, 1);
    }

    public function test_daily_deduplication_is_per_channel_and_resets_at_caracas_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 03:59:00', 'UTC'));
        $user = $this->customerUser();
        Queue::fake([SendCustomerNotification::class]);
        Mail::fake();
        Http::fake([self::ENDPOINT => Http::response(['messages' => [['id' => 'wamid.fake']]])]);
        $service = app(CustomerNotificationService::class);
        $event = new SubscriptionExpiring('customer:1:end', 'Ana', 'Plan', '02/12/2026');
        $recipient = NotificationRecipient::fromCustomer($user->customer);

        $service->send($event, $recipient);
        $service->send($event, $recipient);
        Queue::assertPushed(SendCustomerNotification::class, 2);
        foreach (Queue::pushed(SendCustomerNotification::class) as $job) {
            $job->handle($service);
            $job->handle($service);
        }
        Mail::assertSent(CustomerEventMail::class, 1);
        Http::assertSentCount(1);

        $this->travelTo(Carbon::parse('2026-11-30 04:00:00', 'UTC'));
        Queue::fake([SendCustomerNotification::class]);
        $service->send($event, $recipient);
        foreach (Queue::pushed(SendCustomerNotification::class) as $job) {
            $job->handle($service);
        }

        Mail::assertSent(CustomerEventMail::class, 2);
        Http::assertSentCount(2);
    }

    public function test_expiry_command_selects_today_and_three_days_and_only_the_current_workshop_subscription(): void
    {
        $this->travelTo(Carbon::parse('2026-11-29 16:00:00', 'UTC'));
        $user = $this->customerUser();
        $user->customer->update(['is_fleet_premium' => true, 'fleet_expires_at' => '2026-12-02 15:30:00']);
        $today = $this->customerUser(false);
        $today->customer->update(['is_fleet_premium' => false, 'fleet_expires_at' => '2026-11-29 04:00:00']);
        $other = $this->customerUser(false);
        $other->customer->update(['is_fleet_premium' => true, 'fleet_expires_at' => '2026-12-01 15:00:00']);
        $unpaid = $this->customerUser(false);
        $unpaid->customer->update(['is_fleet_premium' => false, 'fleet_expires_at' => '2026-12-02 15:00:00']);
        $company = Company::create(['name' => 'Taller', 'slug' => 'taller-notification', 'status' => 'active']);
        User::factory()->create(['company_id' => $company->id, 'role' => 'company_admin', 'is_active' => true]);
        $inactiveAdmin = User::factory()->create(['company_id' => $company->id, 'role' => 'company_admin', 'is_active' => false]);
        $plan = SubscriptionPlan::create(['name' => 'Profesional', 'slug' => 'professional-notification', 'monthly_price' => 10]);
        foreach (['2026-11-29', '2026-12-02'] as $date) {
            $company->subscriptions()->create([
                'subscription_plan_id' => $plan->id, 'status' => 'active',
                'starts_at' => '2026-11-01', 'ends_at' => $date,
            ]);
        }
        Queue::fake([SendCustomerNotification::class]);

        $this->artisan('notifications:subscription-expiry')->assertSuccessful();
        $this->artisan('notifications:subscription-expiry')->assertSuccessful();

        Queue::assertPushed(SendCustomerNotification::class, 4);
        Queue::assertPushed(SendCustomerNotification::class, fn ($job) => $job->event instanceof SubscriptionExpiring
            && $job->event->plan === 'Profesional' && $job->event->expiresAt === '02/12/2026'
            && $job->channel === 'email');
        Queue::assertNotPushed(SendCustomerNotification::class,
            fn ($job) => $job->recipient->userId === $inactiveAdmin->id || $job->recipient->userId === $unpaid->id);
    }

    private function customerUser(bool $verified = true): User
    {
        $customer = Customer::create(['full_name' => 'Ana Pérez', 'email' => fake()->unique()->safeEmail(), 'phone' => '04121234567']);
        if ($verified) {
            $customer->forceFill(['whatsapp_phone_verified_at' => now(), 'whatsapp_verified_phone' => '584121234567'])->save();
        }

        return User::factory()->create([
            'role' => 'customer', 'customer_id' => $customer->id, 'email' => $customer->email,
            'is_active' => true, 'account_status' => 'ACTIVE',
        ]);
    }
}
