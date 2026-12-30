<?php

return [

    /*
    | Who can create an account: "open" (anyone), "invite" (only people with a
    | pending team invitation) or "closed" (nobody).
    */
    'registration' => env('MALKA_REGISTRATION', 'invite'),

    /*
    | Public page that presents Malka Mail, in / and /en. Without it, / goes to
    | the login. The texts are in lang/{locale}/landing.php.
    */
    'landing' => (bool) env('MALKA_LANDING', false),

    /*
    | Monthly prices of that page, in US dollars. "mailchimp" is the regular
    | price of its Essentials plan for the same contacts and emails, taken from
    | https://mailchimp.com/pricing/marketing/ on the date below.
    */
    'prices_checked_at' => '2026-12-30',
    'prices' => [
        ['contacts' => 100, 'emails' => 300, 'price' => 0, 'mailchimp' => 0],
        ['contacts' => 500, 'emails' => 5_000, 'price' => 6, 'mailchimp' => 13],
        ['contacts' => 1_500, 'emails' => 15_000, 'price' => 12, 'mailchimp' => 26.5],
        ['contacts' => 2_500, 'emails' => 25_000, 'price' => 20, 'mailchimp' => 45],
        ['contacts' => 5_000, 'emails' => 50_000, 'price' => 35, 'mailchimp' => 75],
        ['contacts' => 10_000, 'emails' => 100_000, 'price' => 50, 'mailchimp' => 110],
        ['contacts' => 20_000, 'emails' => 200_000, 'price' => 100, 'mailchimp' => 230],
    ],

    /*
    | Interface languages. Adding one requires a lang/{locale}.json file.
    */
    'locales' => [
        'es' => 'Español',
        'en' => 'English',
    ],

    /*
    | The AGPL requires offering the source code to network users. If you
    | modify Malka Mail, point this to your own version of the code.
    */
    'source_url' => env('MALKA_SOURCE_URL', 'https://github.com/MalkSof/malkaemail'),

    /*
    | Comma separated IPs of the reverse proxies in front of the application.
    */
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

    /*
    | Empty: each company connects its own SES or SMTP account. "ses": every
    | company sends through this server's AWS identity and SES_REGION.
    | "fake" accepts everything and sends nothing (not in production).
    */
    'platform_provider' => env('MALKA_PLATFORM_PROVIDER') ?: null,
    'ses_region' => env('SES_REGION', 'us-east-1'),

    /*
    | Only with the "ses" platform provider. Events arrive by one of two ways:
    | the topic calls /webhooks/ses/platform, or a queue is read.
    */
    // Only if SES is in another AWS account: the role that the server assumes there.
    'ses_role_arn' => env('SES_ROLE_ARN') ?: null,
    // With the account number, each company gets its own SES tenant.
    'ses_account_id' => env('SES_ACCOUNT_ID') ?: null,
    'ses_configuration_set' => env('SES_CONFIGURATION_SET') ?: null,
    'ses_topic_arn' => env('SES_TOPIC_ARN') ?: null,
    'ses_queue_url' => env('SES_QUEUE_URL') ?: null,

    /*
    | SMTP hosts allowed even with a private address or without TLS, such as an
    | internal relay. Only the server administrator can set them.
    */
    'trusted_smtp_hosts' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('MALKA_TRUSTED_SMTP_HOSTS', '')))))),

    /*
    | Program that compiles the emails (resources/mjml/compile.mjs).
    */
    'node' => env('MALKA_NODE', 'node'),

    /*
    | Public address of the images when a CDN serves them, without the final
    | slash. Empty: the application serves them.
    */
    'media_url' => ($mediaUrl = rtrim((string) env('MALKA_MEDIA_URL', ''), '/')) !== '' ? $mediaUrl : null,
    'max_media_mb' => (int) env('MALKA_MAX_MEDIA_MB', 500),

    /*
    | "Sent with Malka Mail" in the footer of the campaigns.
    */
    'powered_by' => (bool) env('MALKA_POWERED_BY', false),
    'powered_by_url' => env('MALKA_POWERED_BY_URL', 'https://github.com/MalkSof/malkaemail'),

    /*
    | Emails per second. Amazon SES reports its own limit.
    */
    'smtp_rate' => (int) env('MALKA_SMTP_RATE', 5),
    'fake_rate' => (int) env('MALKA_FAKE_RATE', 100),

    // Only for tests: file where FakeProvider writes what it accepts.
    'fake_ledger' => env('MALKA_FAKE_LEDGER'),

    /*
    | Emails per day of each company, unless the administrator gives it another
    | number. Empty: no limit.
    */
    'daily_limit' => is_numeric(env('MALKA_DAILY_LIMIT')) ? (int) env('MALKA_DAILY_LIMIT') : null,

    /*
    | Whether the administrator must approve each company before it can send.
    */
    'require_approval' => (bool) env('MALKA_REQUIRE_APPROVAL', false),

    /*
    | A company is warned when, in 30 days, it passes one of these percentages
    | having sent the minimum, or suspended with auto_suspend. Empty: never.
    | Amazon reviews accounts from 5% of bounces and 0.1% of complaints.
    */
    'auto_suspend' => (bool) env('MALKA_AUTO_SUSPEND', false),
    'max_bounces' => is_numeric(env('MALKA_MAX_BOUNCES', 4)) ? (float) env('MALKA_MAX_BOUNCES', 4) : null,
    'max_complaints' => is_numeric(env('MALKA_MAX_COMPLAINTS', 0.1)) ? (float) env('MALKA_MAX_COMPLAINTS', 0.1) : null,
    'reputation_min_sent' => (int) env('MALKA_REPUTATION_MIN_SENT', 1000),

    /*
    | Owners can export contacts and change how emails are sent. Administrators
    | of the server always need two-factor authentication.
    */
    'owners_need_two_factor' => (bool) env('MALKA_OWNERS_NEED_2FA', false),

    /*
    | Months that opens, clicks and deliveries are kept. The totals of the
    | campaigns are not affected.
    */
    'events_months' => (int) env('MALKA_EVENTS_MONTHS', 13),

    'max_domains' => (int) env('MALKA_MAX_DOMAINS', 20),

];
