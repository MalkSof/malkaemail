<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A company that asked for an account from the public page. It is deleted when
 * the account is created.
 *
 * Classification: confidential (email of a person).
 *
 * @property int $id
 * @property string $company
 * @property string $email
 * @property string|null $message
 * @property string $locale
 * @property string|null $code
 * @property Carbon|null $invited_at
 * @property Carbon $created_at
 */
#[Fillable(['company', 'email', 'message', 'locale'])]
class AccessRequest extends Model
{
    public const VALID_DAYS = 30;

    /** The request that an administrator accepted with this code, if it has not expired. */
    public static function invited(mixed $code): ?self
    {
        return is_string($code) && $code !== ''
            ? self::where('code', $code)->where('invited_at', '>', now()->subDays(self::VALID_DAYS))->first()
            : null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['invited_at' => 'datetime'];
    }
}
