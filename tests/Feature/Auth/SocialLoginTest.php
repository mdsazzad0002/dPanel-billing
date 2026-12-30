<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\DengrwebProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.dengrweb.client_id' => 'id', 'services.dengrweb.client_secret' => 'secret']);
        foreach (['google', 'facebook'] as $provider) {
            Setting::write([
                "{$provider}_enabled" => '1',
                "{$provider}_client_id" => 'id',
                "{$provider}_client_secret" => Crypt::encryptString('secret'),
            ]);
        }
    }

    /** @param array<string, mixed> $attributes */
    private function comeBack(string $provider, array $attributes = [], string $intent = 'login'): TestResponse
    {
        Socialite::fake($provider, SocialUser::fake(['id' => 'p-1', 'name' => 'Rahim', 'email' => 'rahim@example.com', 'email_verified' => true, ...$attributes]));

        return $this->withSession(['social.intent' => $intent])->get(route('social.callback', [$provider, 'code' => 'x']));
    }

    public function test_the_login_page_offers_only_enabled_providers(): void
    {
        config(['services.dengrweb.client_secret' => '']);
        Setting::write(['facebook_enabled' => '0']);

        $this->get(route('login'))->assertInertia(fn ($page) => $page->has('providers', 1)->where('providers.0.key', 'google'));
        $this->get(route('social.login', 'facebook'))->assertNotFound();
        $this->get(route('social.login', 'dengrweb'))->assertNotFound();
        $this->get('/auth/github/login')->assertNotFound();
    }

    public function test_the_form_over_the_store_offers_the_same_and_only_to_guests(): void
    {
        $this->get(route('home'))->assertInertia(fn ($page) => $page
            ->has('login_options.providers', 3)->where('login_options.can_reset_password', true)->has('login_options.password_rules'));
        $this->from(route('home'))->post(route('login'), ['email' => 'a@example.com', 'password' => 'wrong'])
            ->assertRedirect(route('home'))->assertSessionHasErrors('email');

        $this->actingAs(User::factory()->create())->get(route('home'))->assertInertia(fn ($page) => $page->where('login_options', null));
    }

    public function test_the_login_button_leads_to_the_provider_with_a_state(): void
    {
        $target = $this->get(route('social.login', 'google'))->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/', $target);
        $this->assertStringContainsString('state=', $target);
        $this->assertStringContainsString(urlencode(route('social.callback', 'google')), $target);
    }

    public function test_dengrweb_accounts_gets_a_challenge_and_its_profile_is_understood(): void
    {
        $target = (string) $this->get(route('social.login', 'dengrweb'))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.dengrweb.com/oauth/authorize?', $target);
        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
        $this->assertSame(['id', 'S256', 'profile email phone gender', 'code', route('social.callback', 'dengrweb')], [$query['client_id'], $query['code_challenge_method'], $query['scope'], $query['response_type'], $query['redirect_uri']]);
        $this->assertNotEmpty($query['code_challenge']);
        $this->assertNotEmpty($query['state']);

        $sent = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], '{"token_type":"Bearer","expires_in":43200,"access_token":"token-1","refresh_token":"r"}'),
            new Response(200, [], '{"id":"42","name":"Rahim Uddin","avatar":null,"email":"rahim@accounts.dengrweb.com","email_verified":true,"username":"rahim"}'),
        ]));
        $stack->push(Middleware::history($sent));
        $provider = Socialite::driver('dengrweb');
        $this->assertInstanceOf(DengrwebProvider::class, $provider);
        $request = Request::create('/', 'GET', ['code' => 'c', 'state' => $query['state']]);
        $request->setLaravelSession(session()->driver());
        $user = $provider->setRequest($request)->setHttpClient(new Client(['handler' => $stack]))->user();

        $this->assertSame(['42', 'rahim@accounts.dengrweb.com', 'Rahim Uddin'], [$user->getId(), $user->getEmail(), $user->getName()]);
        parse_str((string) $sent[0]['request']->getBody(), $body);
        $this->assertSame($query['code_challenge'], rtrim(strtr(base64_encode(hash('sha256', $body['code_verifier'], true)), '+/', '-_'), '='));
        $this->assertSame('Bearer token-1', $sent[1]['request']->getHeaderLine('Authorization'));
    }

    public function test_dengrweb_accounts_verified_the_email(): void
    {
        $user = User::factory()->create(['email' => 'rahim@example.com']);

        $this->comeBack('dengrweb')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    private const DETAILS = ['avatar' => 'https://img.example.com/1.png', 'phone_number' => '+880 1712 345678', 'gender' => 'male', 'country' => 'BD'];

    public function test_dengrweb_accounts_brings_the_picture_and_details_and_updates_them(): void
    {
        $this->comeBack('dengrweb', self::DETAILS)->assertRedirect(route('dashboard'));
        $user = User::query()->sole();
        $this->assertNull($user->phone, 'Nobody verified it.');
        $this->get(route('profile.edit'))->assertInertia(fn ($page) => $page
            ->where('auth.user.avatar', 'https://img.example.com/1.png')->where('auth.user.id', $user->id)->missing('auth.user.password')
            ->where('dengrweb', ['avatar' => 'https://img.example.com/1.png', 'phone' => '+880 1712 345678', 'gender' => 'male'])
            ->where('profile.phone', '+880 1712 345678')->where('profile.country', 'BD')->where('profile.address', null));

        $this->post(route('logout'));
        $this->comeBack('dengrweb', [...self::DETAILS, 'avatar' => 'https://img.example.com/2.png', 'gender' => null]);
        $account = $user->socialAccounts()->sole();
        $this->assertSame(['https://img.example.com/2.png', null], [$account->avatar, $account->gender]);

        $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->get(route('admin.customers.show', $user))
            ->assertInertia(fn ($page) => $page->where('dengrweb.avatar', 'https://img.example.com/2.png')->where('auth.user.avatar', null));
    }

    public function test_connecting_dengrweb_accounts_brings_the_details_but_not_the_name(): void
    {
        $user = User::factory()->create(['name' => 'Own Name', 'email' => 'own@example.com']);
        $this->actingAs($user);
        $this->comeBack('dengrweb', self::DETAILS, 'connect')->assertSessionHasNoErrors();

        $this->assertSame('male', $user->dengrwebAccount()?->gender);
        $this->assertSame(['Own Name', 'own@example.com'], [$user->refresh()->name, $user->email]);
    }

    public function test_a_new_name_or_email_there_is_followed_unless_it_was_changed_here(): void
    {
        $this->comeBack('dengrweb');
        $user = User::query()->sole();
        $again = function (array $attributes) use ($user): array {
            $this->post(route('logout'));
            $this->comeBack('dengrweb', $attributes)->assertRedirect(route('dashboard'));

            return [$user->refresh()->name, $user->email];
        };

        $this->assertSame(['Karim', 'karim@example.com'], $again(['name' => 'Karim', 'email' => 'karim@example.com']));
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame(['Karim', 'karim@example.com'], $again(['name' => 'Karim', 'email' => 'unsure@example.com', 'email_verified' => false]));

        $user->forceFill(['name' => 'Own Name', 'email' => 'own@example.com'])->save();
        $this->assertSame(['Own Name', 'own@example.com'], $again(['name' => 'Other', 'email' => 'other@example.com']));
    }

    public function test_an_email_of_someone_else_or_of_staff_is_not_taken_over(): void
    {
        $this->comeBack('dengrweb');
        $user = User::query()->sole();
        User::factory()->create(['email' => 'taken@example.com']);
        $this->post(route('logout'));
        $this->comeBack('dengrweb', ['email' => 'taken@example.com'])->assertRedirect(route('dashboard'));
        $this->assertSame('rahim@example.com', $user->refresh()->email);

        $user->forceFill(['role' => 'staff'])->save();
        $user->socialAccounts()->update(['email' => 'rahim@example.com']);
        $this->post(route('logout'));
        $this->comeBack('dengrweb', ['email' => 'new@example.com']);
        $this->assertSame('rahim@example.com', $user->refresh()->email);
    }

    public function test_odd_details_are_left_out(): void
    {
        $this->comeBack('dengrweb', ['avatar' => 'javascript:alert(1)', 'phone_number' => 'call me', 'gender' => 'x', 'country' => 'Bangladesh'])->assertRedirect(route('dashboard'));

        $account = User::query()->sole()->socialAccounts()->sole();
        $this->assertSame([null, null, null, null], [$account->avatar, $account->phone, $account->gender, $account->country]);
    }

    public function test_a_callback_with_a_wrong_state_is_refused(): void
    {
        $this->withSession(['social.intent' => 'login', 'state' => 'right'])
            ->get(route('social.callback', ['google', 'code' => 'x', 'state' => 'wrong']))
            ->assertRedirect(route('login'))->assertSessionHasErrors('social');
        $this->assertGuest();
    }

    public function test_a_new_person_gets_a_client_account_and_can_come_back(): void
    {
        $this->comeBack('google')->assertRedirect(route('dashboard'));

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('client', $user->role->value);
        $this->assertFalse($user->hasPassword());
        $this->assertTrue($user->hasVerifiedEmail());
        $this->get(route('security.edit'))->assertOk();

        $this->post(route('logout'));
        // The provider's id counts, not the address.
        $this->comeBack('google', ['email' => 'new@example.com'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::query()->count());
    }

    public function test_facebook_does_not_verify_the_email(): void
    {
        $this->comeBack('facebook')->assertRedirect(route('dashboard'));

        $this->assertFalse(User::query()->sole()->hasVerifiedEmail());
    }

    public function test_facebook_without_an_email_creates_nothing(): void
    {
        $this->comeBack('facebook', ['email' => null])->assertSessionHasErrors('social');

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_an_existing_account_is_only_linked_when_both_sides_verified_the_email(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'rahim@example.com']);

        $this->comeBack('google')->assertRedirect(route('login'))->assertSessionHasErrors('social');
        $this->assertGuest();

        $user->markEmailAsVerified();
        $this->comeBack('facebook')->assertSessionHasErrors('social');
        $this->comeBack('google', ['email_verified' => false])->assertSessionHasErrors('social');
        $this->assertGuest();

        $this->comeBack('google')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_admin_is_never_linked_by_email(): void
    {
        User::factory()->admin()->create(['email' => 'rahim@example.com']);

        $this->comeBack('google')->assertSessionHasErrors('social');
        $this->assertGuest();
    }

    public function test_two_factor_authentication_is_still_asked(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $user->socialAccounts()->create(['provider' => 'google', 'provider_id' => 'p-1']);

        $this->comeBack('google')->assertRedirect(route('two-factor.login'))->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_connecting_needs_the_password_and_a_free_provider_account(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('social.connect', 'google'))->assertRedirect(route('password.confirm'));

        $this->comeBack('google', intent: 'connect')->assertRedirect(route('security.edit'))->assertSessionHasNoErrors();
        $this->assertSame(1, $user->socialAccounts()->count());

        $other = User::factory()->create();
        $this->actingAs($other);
        $this->comeBack('google', intent: 'connect')->assertSessionHasErrors('social');
        $this->assertSame(0, $other->socialAccounts()->count());
    }

    public function test_the_last_way_to_log_in_cannot_be_removed(): void
    {
        $this->comeBack('google');
        $user = User::query()->sole();

        $this->delete(route('social.disconnect', 'google'))->assertSessionHasErrors('social');
        $this->assertSame(1, $user->socialAccounts()->count());

        $this->put(route('user-password.update'), ['password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->hasPassword());
        $this->actingAs($user)->delete(route('social.disconnect', 'google'))->assertSessionHasNoErrors();
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_someone_without_a_password_confirms_with_the_provider(): void
    {
        $this->comeBack('google');
        $user = User::query()->sole();
        $this->travel(4)->hours();

        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->put(route('user-password.update'), ['password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasErrors('current_password');

        $this->comeBack('google', ['id' => 'someone-else'], 'confirm')->assertSessionHasErrors('social');
        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));

        $this->comeBack('google', intent: 'confirm')->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk();
        $this->assertNotNull($user->fresh());
    }

    public function test_someone_who_forgot_the_password_sets_a_new_one_after_dengrweb_accounts(): void
    {
        $user = User::factory()->create();
        $new = ['password' => 'new-password', 'password_confirmation' => 'new-password'];
        $this->actingAs($user);
        $this->comeBack('dengrweb', intent: 'connect');
        $this->get(route('password.confirm'))->assertInertia(fn ($page) => $page->has('providers', 1)->where('providers.0.key', 'dengrweb'));
        $this->put(route('user-password.update'), $new)->assertSessionHasErrors('current_password');

        // Somebody else's account there does not help.
        $this->comeBack('dengrweb', ['id' => 'someone-else'], 'confirm')->assertSessionHasErrors('social');
        $this->put(route('user-password.update'), $new)->assertSessionHasErrors('current_password');

        $this->comeBack('dengrweb', intent: 'confirm')->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertInertia(fn ($page) => $page->where('hasPassword', true)->where('needsCurrentPassword', false));
        $this->travel(11)->minutes();
        $this->put(route('user-password.update'), $new)->assertSessionHasErrors('current_password');

        $this->comeBack('dengrweb', intent: 'confirm');
        $this->put(route('user-password.update'), $new)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-password', (string) $user->refresh()->password));
        // Only once.
        $this->put(route('user-password.update'), $new)->assertSessionHasErrors('current_password');
    }

    public function test_next_to_a_password_the_provider_has_to_ask_for_a_login(): void
    {
        $user = User::factory()->create();
        foreach (['dengrweb', 'google'] as $provider) {
            $user->socialAccounts()->create(['provider' => $provider, 'provider_id' => 'p-1']);
        }
        $this->actingAs($user);
        $this->assertStringContainsString('prompt=login', (string) $this->get(route('social.confirm', 'dengrweb'))->headers->get('Location'));

        // Google cannot be told to.
        $this->comeBack('google', intent: 'confirm')->assertSessionHasErrors('social');
        $this->put(route('user-password.update'), ['password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasErrors('current_password');
    }

    public function test_an_account_without_a_password_refuses_password_logins(): void
    {
        $this->comeBack('google');
        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => 'rahim@example.com', 'password' => 'anything'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
