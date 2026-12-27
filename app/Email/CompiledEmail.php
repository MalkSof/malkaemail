<?php

namespace App\Email;

final readonly class CompiledEmail
{
    /** Gmail hides what goes over this size. */
    public const GMAIL_LIMIT = 102 * 1024;

    public function __construct(public string $mjml, public string $html, public string $text) {}

    public function isClippedByGmail(): bool
    {
        return strlen($this->html) > self::GMAIL_LIMIT;
    }
}
