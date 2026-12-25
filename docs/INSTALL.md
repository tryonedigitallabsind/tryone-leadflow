# Install and deploy

## Docker Compose

```sh
cat > .env <<EOF
APP_KEY=base64:$(openssl rand -base64 32)
DB_PASSWORD=$(openssl rand -hex 16)
APP_URL=http://localhost:8000
LEADFLOW_ALLOW_REGISTRATION=true
EOF
docker compose up -d --build
```

This starts the web app, a queue worker, the scheduler and MySQL. Open the address and create the first account.
Then set `LEADFLOW_ALLOW_REGISTRATION=false` and run `docker compose up -d` again if the server is reachable by others.

## Conventional PHP hosting

1. Build on your computer: `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build`.
2. Upload the project (including `vendor` and `public/app`) outside the web root, and point the domain at `public/`.
3. Create a MySQL database. Copy `.env.example` to `.env`; set `APP_KEY`, `APP_URL`, the `DB_*` values, `MAIL_*`, and `SESSION_SECURE_COOKIE=true` with HTTPS.
4. Run `php artisan migrate --force`.
5. Add one cron job, every minute: `php /path/to/artisan schedule:run`.
6. Reminder emails are queued. Without a permanent worker, add another cron job: `php /path/to/artisan queue:work --stop-when-empty`.

Never expose the project root or `.env` to the web.
