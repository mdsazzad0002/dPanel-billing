<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Auth\DengrwebProvider;
use App\Support\Impersonation;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Socialite\Facades\Socialite;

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
        Socialite::extend('dengrweb', fn () => Socialite::buildProvider(DengrwebProvider::class, (array) config('services.dengrweb')));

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
