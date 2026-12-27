<?php

namespace App\Mail;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** One message for one recipient. The same MIME is used by every provider. */
final readonly class OutgoingEmail
{
    /** @param array<string, string> $headers */
    public function __construct(
        public string $fromEmail,
        public string $fromName,
        public string $to,
        public string $subject,
        public string $html,
        public string $text,
        public array $headers = [],
        public ?string $replyTo = null,
        /** Our id. Providers with events send it back. */
        public ?string $reference = null,
    ) {}

    public function toMime(): Email
    {
        $email = (new Email)
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($this->to)
            ->subject($this->subject)
            ->html($this->html)
            ->text($this->text);

        if ($this->replyTo !== null) {
            $email->replyTo($this->replyTo);
        }

        foreach ($this->headers as $name => $value) {
            $email->getHeaders()->addTextHeader($name, $value);
        }

        return $email;
    }
}
