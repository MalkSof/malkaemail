# Changelog

Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Versions follow
[Semantic Versioning](https://semver.org).

## [0.3.2] - 2026-12-30

### Security

- Update the build tools, which had known vulnerabilities. 0.3.0 and 0.3.1 have no image because of them

## [0.3.1] - 2026-12-30

### Changed

- New look of the public page, with a price chooser

## [0.3.0] - 2026-12-30

### Added

- Monthly prices in the public page, next to those of Mailchimp
- Campaigns are built in four steps, with a review of what is missing and the inbox preview
- Pictures of the templates and of the designs ready to use

### Changed

- New look of the application, which also works better on phones
- Reports show how many people reached each step

## [0.2.0] - 2026-12-28

### Added

- Optional public page in Spanish and English, with guides in Spanish (`MALKA_LANDING`)
- Access requests: a company asks for an account and an administrator invites it
- Sitemap, structured data and social images. Search engines no longer index the application itself

### Security

- Update the email validator, which allowed SMTP commands in an address

## [0.1.0] - 2026-12-27

First version.

### Added

- Login, email verification, two-factor authentication and passkeys
- Companies with owner, editor and viewer roles, and isolation between them
- Registration modes: open, by invitation or closed
- Activity log per company
- Interface in Spanish and English
- Installation with Docker Compose
- Amazon SES and SMTP providers, with encrypted credentials
- Sending domains with ownership, DKIM and DMARC checks
- Contacts with lists, tags, custom fields and consent history
- CSV import that resumes where it stopped, with a report of the skipped rows
- Segments and contact export
- Blocked addresses, which stay blocked after deleting or importing the contact again
- Visual email editor with templates, images, contact data, preview and test emails
- Campaigns that can be scheduled, paused, resumed and cancelled, and never repeat an email
- Reports with deliveries, opens, clicks, bounces, complaints and unsubscribes
- One-click unsubscribe (RFC 8058)
- Administration: approve, limit and suspend companies, automatic suspension and abuse reports
- SES tenants for each company on shared servers
