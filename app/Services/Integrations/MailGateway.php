<?php

namespace App\Services\Integrations;

use App\Models\Integration;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Talks SMTP with the client's own mailbox (their credentials, their server). */
final class MailGateway
{
    private const PORTS = [25, 465, 587, 2525];

    /* ---------------------------------------------------------------- config ---- */

    /** @return array{host:string,port:int,encryption:string,username:string,password:string,provider:string} */
    public static function configFor(Integration $i): array
    {
        $s = $i->settings ?? [];
        $c = $i->credentials ?? [];

        return [
            'provider'   => $i->provider,
            'host'       => (string) ($s['host'] ?? ''),
            'port'       => (int) ($s['port'] ?? 587),
            'encryption' => (string) ($s['encryption'] ?? 'tls'),
            'username'   => (string) ($c['username'] ?? $i->email),
            'password'   => (string) ($c['password'] ?? ''),
        ];
    }

    /**
     * Refuses hosts that would make OUR server talk to something internal (localhost, 10.x, 192.168.x, metadata IP …).
     * The client chooses the host for "Custom SMTP", so this is the guard against SSRF.
     */
    public static function assertSafeTarget(string $host, int $port): void
    {
        $local = (bool) config('integrations.allow_local', false);

        if (! $local && ! in_array($port, self::PORTS, true)) {
            throw new MailGatewayException('Port must be one of ' . implode(', ', self::PORTS) . '.');
        }

        if ($port < 1 || $port > 65535) {
            throw new MailGatewayException('Enter a valid port number.');
        }

        if (! preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', $host) && ! filter_var($host, FILTER_VALIDATE_IP) && ! ($local && $host === 'localhost')) {
            throw new MailGatewayException('That does not look like a valid SMTP server name.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if (! $ips) {
            throw new MailGatewayException("Could not find the server \"{$host}\". Check the spelling of the SMTP host.");
        }

        if ($local) {
            return;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new MailGatewayException('That server address is not allowed. Use your mail provider\'s public SMTP host.');
            }
        }
    }

    private static function transport(array $cfg): EsmtpTransport
    {
        self::assertSafeTarget($cfg['host'], $cfg['port']);

        // ssl = implicit TLS (usually 465). tls = STARTTLS upgrade (usually 587) — Symfony upgrades automatically when offered.
        $t = new EsmtpTransport($cfg['host'], $cfg['port'], $cfg['encryption'] === 'ssl');
        $t->setUsername($cfg['username']);
        $t->setPassword($cfg['password']);
        $t->getStream()->setTimeout(15);

        return $t;
    }

    /* ----------------------------------------------------------------- test ---- */

    /** Opens the connection and signs in. Returns normally on success, throws MailGatewayException otherwise. */
    public static function test(array $cfg): void
    {
        $t = self::transport($cfg);

        try {
            $t->start();
        } catch (TransportExceptionInterface $e) {
            throw self::explain($e, $cfg);
        } finally {
            try { $t->stop(); } catch (\Throwable $e) { /* already closed */ }
        }
    }

    /* ----------------------------------------------------------------- send ---- */

    /**
     * @param  array{to:string[],cc?:string[],bcc?:string[],subject:string,html:string,text?:string,attachments?:array<int,array{path:string,name:string,mime:?string}>} $m
     */
    public static function send(Integration $i, array $m): void
    {
        $cfg = self::configFor($i);

        $mail = (new Email())
            ->from(new Address($i->email, (string) ($i->display_name ?: '')))
            ->replyTo(new Address($i->email, (string) ($i->display_name ?: '')))
            ->subject($m['subject'] !== '' ? $m['subject'] : '(no subject)')
            ->html($m['html'])
            ->text($m['text'] ?? HtmlSanitizer::toText($m['html']));

        foreach ($m['to'] as $a)            { $mail->addTo($a); }
        foreach ($m['cc'] ?? [] as $a)      { $mail->addCc($a); }
        foreach ($m['bcc'] ?? [] as $a)     { $mail->addBcc($a); }
        foreach ($m['attachments'] ?? [] as $f) {
            $mail->attachFromPath($f['path'], $f['name'], $f['mime'] ?: null);
        }

        $transport = self::transport($cfg);

        try {
            (new Mailer($transport))->send($mail);
        } catch (TransportExceptionInterface $e) {
            throw self::explain($e, $cfg);
        } finally {
            try { $transport->stop(); } catch (\Throwable $e) { /* already closed */ }
        }
    }

    /* --------------------------------------------------------------- errors ---- */

    private static function explain(\Throwable $e, array $cfg): MailGatewayException
    {
        $raw  = $e->getMessage();
        $low  = strtolower($raw);
        $name = MailProviders::get($cfg['provider'])['name'] ?? 'the mail server';

        if (preg_match('/\b(535|534|530)\b/', $raw) || str_contains($low, 'authenticat') || str_contains($low, 'username and password not accepted') || str_contains($low, 'invalid credentials')) {
            $tip = in_array($cfg['provider'], ['gmail', 'yahoo', 'outlook', 'zoho'], true)
                ? " {$name} needs an app password here, not your normal password."
                : ' Check the username and password.';

            return MailGatewayException::auth("{$name} rejected the sign-in.{$tip}");
        }

        if (str_contains($low, 'timed out') || str_contains($low, 'timeout')) {
            return new MailGatewayException("Connection to {$cfg['host']}:{$cfg['port']} timed out. Check the host, port and encryption — some networks block SMTP.");
        }

        if (str_contains($low, 'connection refused') || str_contains($low, 'could not be established') || str_contains($low, 'unable to connect')) {
            return new MailGatewayException("Could not connect to {$cfg['host']}:{$cfg['port']}. Check the port and encryption (465 = SSL, 587 = TLS).");
        }

        if (str_contains($low, 'ssl') || str_contains($low, 'tls') || str_contains($low, 'crypto')) {
            return new MailGatewayException('Secure connection failed. Try the other encryption option (465 + SSL, or 587 + TLS).');
        }

        if (preg_match('/\b(550|553|554)\b/', $raw)) {
            return new MailGatewayException("{$name} refused this message (it may be blocked as spam or the address is not allowed to send).");
        }

        report($e);

        return new MailGatewayException("Could not talk to {$name}. Please check the settings and try again.");
    }
}