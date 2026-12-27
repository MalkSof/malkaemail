# Malka Mail

[Español](README.es.md)

Open source email marketing for Spanish-speaking shops and small businesses.
An alternative to Brevo and Mailchimp that you can host yourself.
Created by [Malka Digital](https://github.com/MalkSof).

![Report of a campaign](docs/images/report.png)

## What it does

- **Contacts:** lists, tags, custom fields, segments and CSV import with proof of consent.
- **Emails:** visual editor, templates, images and data of each contact.
- **Campaigns:** send, schedule, pause, resume and cancel. Nobody gets the same one twice.
- **Results:** deliveries, opens, clicks, bounces, complaints and unsubscribes.
- **Your provider:** Amazon SES or any SMTP server.
- **Several companies** on one server, isolated from each other, with owners, editors and viewers.

It does not have automations, signup forms, SMS, WhatsApp or a public API yet.

| Editor                                  | First page                                |
| --------------------------------------- | ----------------------------------------- |
| ![Email editor](docs/images/editor.png) | ![First steps](docs/images/dashboard.png) |

The interface is available in Spanish and English.

## Install

You need a server with Docker, Docker Compose, 2 GB of memory and a domain that points to it.

```sh
git clone https://github.com/MalkSof/malkaemail.git
cd malkaemail
cp .env.example .env   # set APP_URL and the MAIL_ values
./install.sh
```

The installer generates the keys, starts the services and asks for the administrator's details. With an
`https://` address the certificate is automatic.

The `MAIL_` values are for the messages of the application, such as password resets. Campaigns go out
through the provider that each company connects on screen.

## Update

Make a [backup](docs/administration.md#copias-de-seguridad) first.

```sh
git pull
docker compose build
docker compose run --rm app php artisan migrate --force
docker compose up -d
```

## Documentation

In Spanish: [campaigns](docs/campaigns.md) · [contacts](docs/contacts.md) ·
[providers and domains](docs/providers.md) · [administration](docs/administration.md).
In English: [permissions](docs/security/permissions.md) · [data](docs/security/data.md) · [contributing](CONTRIBUTING.md).

## Privacy

No telemetry.

## License

[AGPL-3.0](LICENSE). If you offer a modified version over a network, you must share its code: set
`MALKA_SOURCE_URL` to your repository.

[Contributing](CONTRIBUTING.md) · [Security](SECURITY.md) · [Changelog](CHANGELOG.md)
