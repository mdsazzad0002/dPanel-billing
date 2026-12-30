<?php

namespace App\Services\Auth;

use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

/** Dengrweb Accounts, see https://accounts.dengrweb.com/docs. OAuth 2.0 with PKCE. */
class DengrwebProvider extends AbstractProvider implements ProviderInterface
{
    /** @var list<string> */
    protected $scopes = ['profile', 'email', 'phone', 'gender'];

    protected $scopeSeparator = ' ';

    protected $usesPKCE = true;

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->url('/oauth/authorize'), $state);
    }

    protected function getTokenUrl(): string
    {
        return $this->url('/oauth/token');
    }

    /** @return array<string, mixed> */
    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->request('GET', $this->url('/api/user'), [
            'headers' => ['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"],
        ]);

        return (array) json_decode((string) $response->getBody(), true);
    }

    /** @param array<string, mixed> $user */
    protected function mapUserToObject(array $user): User
    {
        // The id stays the same; the email of an account can change.
        return (new User)->setRaw($user)->map([
            'id' => $user['id'] ?? null,
            'nickname' => $user['username'] ?? null,
            'name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
            'avatar' => $user['avatar'] ?? null,
        ]);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.dengrweb.url'), '/').$path;
    }
}
