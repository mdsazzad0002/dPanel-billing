<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Support\Branding;
use App\Support\Impersonation;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Mime\Address;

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
        $this->configureDefaults();

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User && ! Impersonation::isSwitching(request())) {
                ActivityLog::record($event->user, 'login');
            }
        });
        Event::listen(function (Failed $event): void {
            if ($event->user instanceof User) {
                ActivityLog::record($event->user, 'login.failed');
            }
        });
        Event::listen(function (Registered $event): void {
            if ($event->user instanceof User) {
                app(Referrals::class)->joined($event->user, request()->cookie(Referrals::COOKIE));
            }
        });
        // The link to choose a password came by email, so the address is theirs.
        Event::listen(function (PasswordReset $event): void {
            if ($event->user instanceof User && ! $event->user->hasVerifiedEmail()) {
                $event->user->markEmailAsVerified();
            }
        });
        // Emails come from the company name in the settings, unless MAIL_FROM_NAME is another name.
        Event::listen(function (MessageSending $event): void {
            $from = $event->message->getFrom();
            if (count($from) === 1 && $from[0]->getName() === config('app.name')) {
                $event->message->from(new Address($from[0]->getAddress(), Branding::name()));
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
