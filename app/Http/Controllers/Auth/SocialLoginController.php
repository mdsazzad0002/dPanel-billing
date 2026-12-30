<?php

namespace App\Http\Controllers\Auth;

use App\Concerns\FinishesLogin;
use App\Enums\SocialProvider;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\DengrwebProvider;
use App\Services\Auth\ProfileSync;
use App\Support\LoginSettings;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\FacebookProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\Response;

class SocialLoginController extends Controller
{
    use FinishesLogin;

    private const INTENT = 'social.intent';

    public function __construct(private readonly ProfileSync $sync) {}

    public function login(Request $request, SocialProvider $provider): Response
    {
        return $this->leave($request, $provider, 'login');
    }

    /** Add this provider to the account that is logged in. */
    public function connect(Request $request, SocialProvider $provider): Response
    {
        return $this->leave($request, $provider, 'connect');
    }

    /** Stands in for the password of someone who has none, or does not know it. */
    public function confirm(Request $request, SocialProvider $provider): Response
    {
        return $this->leave($request, $provider, 'confirm');
    }

    public function callback(Request $request, SocialProvider $provider): RedirectResponse
    {
        $driver = $this->driver($provider);
        $intent = $request->session()->pull(self::INTENT);
        $user = $request->user();
        $back = match (true) {
            $user === null => 'login',
            $intent === 'confirm' => 'password.confirm',
            $intent === 'connect' => 'security.edit',
            default => 'dashboard',
        };

        if ($request->missing('code')) {
            return $this->fail($back, __('Logging in with :provider was cancelled.', ['provider' => $provider->label()]));
        }
        try {
            $social = $driver->user();
        } catch (InvalidStateException|GuzzleException $e) {
            if ($e instanceof GuzzleException) {
                report($e);
            }

            return $this->fail($back, __(':provider did not confirm who you are. Please try again.', ['provider' => $provider->label()]));
        }
        if (blank($social->getId())) {
            return $this->fail($back, __(':provider did not confirm who you are. Please try again.', ['provider' => $provider->label()]));
        }

        $account = SocialAccount::query()->where('provider', $provider)->where('provider_id', (string) $social->getId())->first();

        return match (true) {
            $user === null && $intent === 'login' => $this->finishLogin($request, $provider, $social, $account),
            $user !== null && $intent === 'connect' => $this->finishConnect($user, $provider, $social, $account),
            $user !== null && $intent === 'confirm' => $this->finishConfirm($request, $user, $provider, $account),
            default => to_route($back),
        };
    }

    public function disconnect(Request $request, SocialProvider $provider): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasPassword() && $user->socialAccounts()->where('provider', '!=', $provider)->doesntExist()) {
            return $this->fail('security.edit', __('Set a password first, or you could not log in again.'));
        }
        $user->socialAccounts()->where('provider', $provider)->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':provider disconnected.', ['provider' => $provider->label()])]);

        return to_route('security.edit');
    }

    private function finishLogin(Request $request, SocialProvider $provider, SocialUser $social, ?SocialAccount $account): RedirectResponse
    {
        $user = $account?->user;
        if ($user === null) {
            $email = Str::lower(trim((string) $social->getEmail()));
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 255) {
                return $this->fail('login', __(':provider did not share an email address. Please sign up with your email.', ['provider' => $provider->label()]));
            }
            try {
                $user = $this->linkOrCreate($provider, $social, $email);
            } catch (UniqueConstraintViolationException) {
                $user = null;
            }
            if ($user === null) {
                return $this->fail('login', __('There is already an account with this email. Log in the way you usually do, then connect :provider under Security.', ['provider' => $provider->label()]));
            }
        }

        $account ??= $user->socialAccounts()->where('provider', $provider)->firstOrFail();
        $this->sync->update($account->setRelation('user', $user), $social);

        return $this->finishLoginOf($request, $user);
    }

    /** Null when the email belongs to an account that this login may not enter. */
    private function linkOrCreate(SocialProvider $provider, SocialUser $social, string $email): ?User
    {
        $verified = $provider->verifiesEmail() && $social instanceof AbstractUser && ($social->getRaw()['email_verified'] ?? false) === true;
        $identity = ['provider' => $provider, 'provider_id' => (string) $social->getId()];
        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            // Both sides must have proven the address. Otherwise somebody could sign up with
            // another person's email and wait for them to log in with Google.
            if (! $verified || ! $user->hasVerifiedEmail() || $user->role !== UserRole::Client) {
                return null;
            }
            $user->socialAccounts()->create($identity);

            return $user;
        }

        $user = DB::transaction(function () use ($social, $email, $verified, $identity): User {
            $user = new User(['name' => Str::limit($social->getName() ?: Str::before($email, '@'), 250, ''), 'email' => $email]);
            $user->email_verified_at = $verified ? now() : null;
            $user->save();
            $user->socialAccounts()->create($identity);

            return $user;
        });
        event(new Registered($user));

        return $user;
    }

    private function finishConnect(User $user, SocialProvider $provider, SocialUser $social, ?SocialAccount $account): RedirectResponse
    {
        if ($account !== null && $account->user_id !== $user->id) {
            return $this->fail('security.edit', __('This :provider account is connected to another user.', ['provider' => $provider->label()]));
        }
        if ($account === null) {
            try {
                $account = $user->socialAccounts()->create(['provider' => $provider, 'provider_id' => (string) $social->getId()]);
            } catch (UniqueConstraintViolationException) {
                return $this->fail('security.edit', __('Disconnect the current :provider account first.', ['provider' => $provider->label()]));
            }
        }
        $this->sync->update($account->setRelation('user', $user), $social);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':provider connected.', ['provider' => $provider->label()])]);

        return to_route('security.edit');
    }

    private function finishConfirm(Request $request, User $user, SocialProvider $provider, ?SocialAccount $account): RedirectResponse
    {
        if ($account?->user_id !== $user->id || ($user->hasPassword() && $provider !== SocialProvider::Dengrweb)) {
            return $this->fail('password.confirm', __('This :provider account is not connected to you.', ['provider' => $provider->label()]));
        }
        $request->session()->passwordConfirmed();
        if ($user->hasPassword()) {
            $request->session()->put(PasswordUpdateRequest::CONFIRMED_ELSEWHERE, now()->unix());
        }

        return redirect()->intended(route('security.edit'));
    }

    private function leave(Request $request, SocialProvider $provider, string $intent): Response
    {
        $driver = $this->driver($provider);
        if ($intent === 'confirm' && $driver instanceof DengrwebProvider && $request->user()?->hasPassword()) {
            // Being logged in there is not enough to replace a password here.
            $driver->with(['prompt' => 'login']);
        }
        $url = $driver->redirect()->getTargetUrl();
        $request->session()->put(self::INTENT, $intent);

        // A full page visit, also when an Inertia form brought us here.
        return Inertia::location($url);
    }

    private function driver(SocialProvider $provider): Provider
    {
        abort_unless(LoginSettings::isEnabled($provider), 404);

        config(["services.{$provider->value}" => [
            ...(array) config("services.{$provider->value}"),
            ...LoginSettings::credentials($provider),
            'redirect' => route('social.callback', $provider),
        ]]);
        $driver = Socialite::driver($provider->value);

        return $driver instanceof FacebookProvider ? $driver->fields(['name', 'email']) : $driver;
    }

    private function fail(string $route, string $message): RedirectResponse
    {
        return to_route($route)->withErrors(['social' => $message]);
    }
}
