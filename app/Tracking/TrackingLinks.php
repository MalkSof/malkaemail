<?php

namespace App\Tracking;

/**
 * Signed links for opens, clicks and unsubscribes. They never expire: a person
 * must be able to unsubscribe from an old email.
 *
 * The key derives from APP_KEY. APP_PREVIOUS_KEYS keeps old links working when
 * it changes.
 */
class TrackingLinks
{
    public function open(int $recipientId): string
    {
        return route('tracking.open', $this->sign('o', $recipientId));
    }

    public function click(int $recipientId, int $linkId): string
    {
        return route('tracking.click', $this->sign('c', $recipientId, $linkId));
    }

    public function unsubscribe(int $recipientId): string
    {
        return route('tracking.unsubscribe', $this->sign('u', $recipientId));
    }

    /**
     * @param  string  $type  A link of one type is not valid for another
     * @return array{int, int}|null Recipient and link, or null when it is not ours
     */
    public function read(string $type, string $token): ?array
    {
        if (preg_match('/\A([0-9a-z]{1,13})-([0-9a-z]{1,13})-([0-9a-f]{32})\z/', $token, $parts) !== 1) {
            return null;
        }

        [, $recipient, $link, $signature] = $parts;

        foreach ([config()->string('app.key'), ...config()->array('app.previous_keys')] as $key) {
            if (hash_equals($this->signature("{$type}-{$recipient}-{$link}", $key), $signature)) {
                return [(int) base_convert($recipient, 36, 10), (int) base_convert($link, 36, 10)];
            }
        }

        return null;
    }

    private function sign(string $type, int $recipientId, int $linkId = 0): string
    {
        $data = base_convert((string) $recipientId, 10, 36).'-'.base_convert((string) $linkId, 10, 36);

        return "{$data}-".$this->signature("{$type}-{$data}", config()->string('app.key'));
    }

    private function signature(string $data, string $key): string
    {
        return substr(hash_hmac('sha256', $data, hash_hkdf('sha256', $key, info: 'malka-mail tracking links')), 0, 32);
    }
}
