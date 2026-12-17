<?php

namespace App\Services\Integrations;

/**
 * Presets for the e-mail apps shown on the Integrations hub.
 * The client types their own address + (app) password; host/port come from here and stay editable under "Advanced".
 * To add a provider: add an entry below and a matching tile colour in lf-integrations.js (PROV_STYLE).
 */
final class MailProviders
{
    public static function all(): array
    {
        return [
            'gmail' => [
                'name'        => 'Gmail',
                'tagline'     => 'Send from your Gmail or Google Workspace address.',
                'host'        => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls',
                'password'    => 'App password',
                'help_url'    => 'https://myaccount.google.com/apppasswords',
                'help_label'  => 'Create an app password',
                'steps'       => [
                    'Turn on 2-Step Verification in your Google account (required by Google).',
                    'Open the app-passwords page and create one named "LeadFlow".',
                    'Copy the 16-character password and paste it below. Your normal Gmail password will not work.',
                ],
            ],
            'yahoo' => [
                'name'        => 'Yahoo Mail',
                'tagline'     => 'Send from your Yahoo Mail address.',
                'host'        => 'smtp.mail.yahoo.com', 'port' => 465, 'encryption' => 'ssl',
                'password'    => 'App password',
                'help_url'    => 'https://login.yahoo.com/account/security',
                'help_label'  => 'Generate an app password',
                'steps'       => [
                    'Open Yahoo Account security and turn on two-step verification.',
                    'Choose "Generate app password", pick "Other app" and name it "LeadFlow".',
                    'Paste the generated password below. Your normal Yahoo password will not work.',
                ],
            ],
            'outlook' => [
                'name'        => 'Outlook.com',
                'tagline'     => 'Outlook, Hotmail and Live addresses.',
                'host'        => 'smtp-mail.outlook.com', 'port' => 587, 'encryption' => 'tls',
                'password'    => 'App password',
                'help_url'    => 'https://account.microsoft.com/security',
                'help_label'  => 'Open Microsoft security settings',
                'steps'       => [
                    'Turn on two-step verification in your Microsoft account security settings.',
                    'Create an app password and paste it below.',
                    'Microsoft is retiring password sign-in for some accounts — if the test fails, use a different provider or Custom SMTP.',
                ],
            ],
            'microsoft365' => [
                'name'        => 'Microsoft 365',
                'tagline'     => 'Work or school mailbox (Exchange Online).',
                'host'        => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls',
                'password'    => 'Password / app password',
                'help_url'    => 'https://learn.microsoft.com/exchange/clients-and-mobile-in-exchange-online/authenticated-client-smtp-submission',
                'help_label'  => 'Microsoft setup guide',
                'steps'       => [
                    'Your admin must allow "Authenticated SMTP" for this mailbox in the Microsoft 365 admin center.',
                    'Use the mailbox password (or an app password if MFA is on) below.',
                ],
            ],
            'zoho' => [
                'name'        => 'Zoho Mail',
                'tagline'     => 'Zoho Mail and Zoho Workplace.',
                'host'        => 'smtp.zoho.com', 'port' => 465, 'encryption' => 'ssl',
                'password'    => 'App password',
                'help_url'    => 'https://accounts.zoho.com/home#security/app_password',
                'help_label'  => 'Create an app-specific password',
                'steps'       => [
                    'In Zoho Accounts → Security, create an application-specific password.',
                    'Indian Zoho accounts use host smtp.zoho.in — change it under Advanced if the test fails.',
                ],
            ],
            'custom' => [
                'name'        => 'Custom SMTP',
                'tagline'     => 'Any other mail server — your hosting, cPanel or business mail.',
                'host'        => '', 'port' => 587, 'encryption' => 'tls',
                'password'    => 'Password',
                'help_url'    => null,
                'help_label'  => null,
                'steps'       => [
                    'Ask your mail host for the SMTP server name, port and whether it uses SSL or STARTTLS.',
                ],
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function keys(): array
    {
        return array_keys(self::all());
    }
}