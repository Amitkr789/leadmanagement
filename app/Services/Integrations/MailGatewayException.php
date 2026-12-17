<?php

namespace App\Services\Integrations;

/** A failure whose message is safe to show to the user. */
class MailGatewayException extends \RuntimeException
{
    /** true when the credentials themselves were rejected (so the account should be flagged "needs attention") */
    public bool $authFailed = false;

    public static function auth(string $message): self
    {
        $e = new self($message);
        $e->authFailed = true;

        return $e;
    }
}