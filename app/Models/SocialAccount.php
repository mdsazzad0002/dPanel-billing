<?php

namespace App\Models;

use App\Enums\SocialProvider;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An account somewhere else, such as Google, that can log in as a user.
 *
 * @property int $id
 * @property int $user_id
 * @property SocialProvider $provider
 * @property string $provider_id
 * @property string|null $name what the provider said at the last login, as all below
 * @property string|null $email
 * @property string|null $avatar
 * @property string|null $phone not verified
 * @property string|null $gender
 * @property string|null $country ISO 3166-1 alpha-2
 * @property-read User $user
 */
#[Fillable(['provider', 'provider_id', 'name', 'email', 'avatar', 'phone', 'gender', 'country'])]
class SocialAccount extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['provider' => SocialProvider::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
