<?php

namespace App\Mail\Events;

use Aws\Sns\Exception\InvalidSnsMessageException;
use Aws\Sns\Message;
use Aws\Sns\MessageValidator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/** Messages that Amazon SNS sends to our address. Nothing is read before checking the signature. */
class SnsReceiver
{
    private const HOST = '/\Asns\.[a-z0-9-]{3,}\.amazonaws\.com(\.cn)?\z/';

    /** @throws InvalidSnsMessageException */
    public function read(string $body, string $topicArn): Message
    {
        $data = json_decode($body, true, 16);

        try {
            $message = new Message(is_array($data) ? $data : []);
        } catch (InvalidArgumentException $e) {
            throw new InvalidSnsMessageException('Not an SNS message.', previous: $e);
        }

        // Before the signature, so strangers cannot make us download certificates.
        if (! is_string($message['TopicArn']) || ! hash_equals($topicArn, $message['TopicArn'])) {
            throw new InvalidSnsMessageException('Unexpected topic.');
        }

        (new MessageValidator($this->certificate(...), self::HOST))->validate($message);

        return $message;
    }

    /** @throws InvalidSnsMessageException */
    public function confirm(Message $message): void
    {
        $url = (string) $message['SubscribeURL'];

        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || preg_match(self::HOST, (string) parse_url($url, PHP_URL_HOST)) !== 1) {
            throw new InvalidSnsMessageException('Unexpected subscription address.');
        }

        Http::timeout(10)->withoutRedirecting()->get($url)->throw();
    }

    private function certificate(string $url): string|false
    {
        $cached = Cache::get("sns-certificate:{$url}");

        if (is_string($cached)) {
            return $cached;
        }

        $response = Http::timeout(10)->withoutRedirecting()->get($url);

        if (! $response->ok()) {
            return false;
        }

        Cache::put("sns-certificate:{$url}", $response->body(), 86400);

        return $response->body();
    }
}
