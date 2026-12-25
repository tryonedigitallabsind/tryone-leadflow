# TRYONE LeadFlow

**Capture. Convert. Grow.** A free, self-hosted CRM for small teams, by [Tryone Digital Labs](https://www.tryonedigitallabsind.com/).

![Dashboard](docs/screenshots/dashboard.png)

## Features

- Organizations, email invitations and four roles: Admin, Manager, Sales executive, Read only
- Leads with owner, priority, value, tags, custom fields, notes, archive, duplicate detection, merge and conversion
- Contacts and companies with their deals and history
- Drag-and-drop pipeline boards, several pipelines, probabilities, lost reasons, stage history
- Tasks and follow-ups with reminders (in the app and by email), repeats and a calendar
- CSV import with column mapping, preview and a report of every skipped or failed row; filtered CSV export
- Lead scoring from rules you can read and edit (not AI)
- Dashboard and reports counted from your own records
- Documented REST API with personal tokens

![Pipeline](docs/screenshots/pipeline.png)

## Quick start

Needs PHP 8.2+, Composer and Node 20+.

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci && npm run build
php artisan serve
```

Open http://localhost:8000 and create the first account. Reminders also need `php artisan schedule:work` and `php artisan queue:work`.

With Docker: see [docs/INSTALL.md](docs/INSTALL.md).

## Documentation

- [Install and deploy](docs/INSTALL.md)
- [Database setup](docs/DATABASE.md)
- [REST API](docs/API.md)
- [Architecture and schema](docs/ARCHITECTURE.md)

## Tests

```sh
php artisan test
npm test
npm run build && cd e2e && npm ci && npx playwright install chromium && npx playwright test
```

## Known limitations

- Email (invitations, password reset, reminders) is off until you configure SMTP; by default messages go to the log. It has not been tested against a real mail provider.
- No two-factor login, no file attachments, no email or WhatsApp inbox, no calendar sync.
- Imports run while you wait, up to 5,000 rows and 2 MB.
- A pipeline board shows the latest 1,000 deals.
- No independent security audit. See [SECURITY.md](SECURITY.md).

MIT licence.
