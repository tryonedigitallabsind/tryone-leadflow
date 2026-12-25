# Database setup

**SQLite** (default): `touch database/database.sqlite && php artisan migrate`. Good for one small team.

**MySQL 8+**: create an empty database and a user with rights on it, then in `.env`:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=leadflow
DB_USERNAME=leadflow
DB_PASSWORD=your-password
```

Run `php artisan migrate --force`. Back up the database and keep `.env` (with `APP_KEY`) safe.
