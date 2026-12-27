<?php

namespace App\Http\Requests\Contacts;

use App\Contacts\EmailAddress;
use Closure;

class StoreSuppressionsRequest extends ContactsRequest
{
    private const MAX = 1000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['emails' => ['required', 'string', 'max:300000', function (string $attribute, mixed $value, Closure $fail): void {
            $values = $this->split((string) $value);

            if (count($values) > self::MAX) {
                $fail(__('Paste up to :max addresses at a time.', ['max' => self::MAX]));

                return;
            }

            // Skipping one silently would let the company write to it.
            foreach ($values as $email) {
                if (EmailAddress::normalize($email) === null) {
                    $fail(__('":value" is not a valid email.', ['value' => mb_substr($email, 0, 80)]));

                    return;
                }
            }
        }]];
    }

    /** @return list<string> */
    public function emails(): array
    {
        return array_values(array_unique(array_filter(array_map(
            EmailAddress::normalize(...),
            $this->split($this->validated('emails')),
        ))));
    }

    /** @return list<string> */
    private function split(string $text): array
    {
        return preg_split('/[\s,;]+/u', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
