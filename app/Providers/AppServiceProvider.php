<?php

namespace App\Providers;

use App\Domain\Companies\Models\Customer;
use App\Domain\Maintenance\Models\MaintenanceOrder;
use App\Domain\Users\Models\PlatformPolicy;
use App\Domain\Users\Models\UserPolicyAcceptance;
use App\Domain\Vehicles\Models\Vehicle;
use App\Models\User;
use App\Observers\CustomerNotificationObserver;
use App\Observers\MaintenanceNotificationObserver;
use App\Observers\VehicleNotificationObserver;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);
        Paginator::useBootstrapFive();
        Customer::observe(CustomerNotificationObserver::class);
        MaintenanceOrder::observe(MaintenanceNotificationObserver::class);
        Vehicle::observe(VehicleNotificationObserver::class);

        Gate::define('verify-whatsapp-phone', fn (User $user): bool => $user->role === 'customer'
            && $user->is_active && $user->account_status === 'ACTIVE' && $user->customer_id !== null);

        RateLimiter::for('whatsapp-otp-send', fn (Request $request): Limit => Limit::perMinutes(10, 3)
            ->by((string) $request->user()->getAuthIdentifier()));
        RateLimiter::for('whatsapp-otp-verify', fn (Request $request): Limit => Limit::perMinute(10)
            ->by((string) $request->user()->getAuthIdentifier()));

        Gate::define('reset-local-system', fn (User $user): bool => app()->environment('local')
            && $user->username === 'jsantana'
            && $user->role === 'super_admin'
            && $user->is_active
            && $user->account_status === 'ACTIVE');

        VerifyEmail::toMailUsing(function (User $user, string $url): MailMessage {
            $message = (new MailMessage)
                ->subject(__('Verify your email address'))
                ->line(__('Please click the button below to verify your email address.'))
                ->action(__('Verify Email Address'), $url)
                ->line(__('If you did not create an account, no further action is required.'));

            if ($user->vehicle_registration_due_at !== null) {
                $message->line('Para completar tu cuenta, verifica tu correo y registra tu primer vehículo dentro de 72 horas desde el registro. Si no registras un vehículo, tu cuenta quedará suspendida preventivamente, sin eliminar tus datos. Si necesitas ayuda, contacta a AutoBitácora.');
            }

            return $message;
        });

        Gate::define('send-maintenance-reminder', fn (User $user, MaintenanceOrder $order): bool => $user->is_active
            && $user->role === 'company_admin'
            && $user->company_id !== null
            && (int) $user->company_id === (int) $order->company_id);

        View::composer(['layouts.app', 'components.sidebar', 'portal.layouts.client'], function ($view) {
            $policy = PlatformPolicy::activePolicy();
            $acceptance = null;
            $globalCompanySubscription = null;
            $globalCompanyCanOperate = false;
            $globalCompanyAccessSuspended = false;

            if (auth()->check() && $policy) {
                $acceptance = UserPolicyAcceptance::where('user_id', auth()->id())
                    ->where('platform_policy_id', $policy->id)
                    ->first();
            }

            $user = auth()->user();
            if ($user && in_array($user->role, ['company_admin', 'mechanic'], true) && $user->company) {
                $globalCompanySubscription = $user->company->currentSubscription;
                $globalCompanyAccessSuspended = $user->company->status === 'suspended';
                $globalCompanyCanOperate = $globalCompanySubscription
                    ? $globalCompanySubscription->isOperable() && ! $globalCompanyAccessSuspended
                    : false;
            }

            $view->with('currentPlatformPolicy', $policy);
            $view->with('userPolicyAcceptance', $acceptance);
            $view->with('globalCompanySubscription', $globalCompanySubscription);
            $view->with('globalCompanyCanOperate', $globalCompanyCanOperate);
            $view->with('globalCompanyAccessSuspended', $globalCompanyAccessSuspended);
        });
    }
}
