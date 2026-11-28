# Deployment Guide

How to run FusterAI in production and keep it up to date. For a first install, start with the [Installation Guide](installation.md).

---

## Production Checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] Strong `APP_KEY`, `DB_PASSWORD`, and Redis `REQUIREPASS`
- [ ] `SESSION_SECURE_COOKIE=true` with HTTPS
- [ ] Real SMTP provider (not the `log` driver)
- [ ] `FILESYSTEM_DISK=s3` for attachment storage (S3, MinIO, Cloudflare R2, Backblaze B2)
- [ ] `SCOUT_DRIVER=meilisearch` for fast full-text search
- [ ] Secure random `REVERB_APP_KEY` and `REVERB_APP_SECRET`
- [ ] Reverse proxy (Nginx or Caddy) in front of the app and Reverb
- [ ] SSL/TLS certificates (e.g. Let's Encrypt)
- [ ] Horizon, Reverb and the scheduler kept running by a process manager (e.g. Supervisor or systemd)

All environment variables are described in the [Configuration Reference](configuration.md).

---

## Required Processes

| Process | Command | Purpose |
|---|---|---|
| Web | PHP-FPM behind Nginx/Caddy | The application |
| Queue workers | `php artisan horizon` | Email, AI, notifications, webhooks |
| WebSockets | `php artisan reverb:start` | Real-time updates and live chat |
| Scheduler | `php artisan schedule:work` (or a cron entry for `schedule:run`) | Email fetch, snooze wake-ups, digests |

If Horizon is not running, background jobs are queued but never processed: no email is fetched or sent and no AI suggestions appear.

---

## Nginx — WebSocket Proxy

```nginx
# Proxy Reverb WebSocket connections
location /app {
    proxy_pass         http://localhost:8080;
    proxy_http_version 1.1;
    proxy_set_header   Upgrade $http_upgrade;
    proxy_set_header   Connection "Upgrade";
    proxy_set_header   Host $host;
}
```

---

## Cache for Production

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
npm run build
```

---

## Scale Horizon Workers

Edit `config/horizon.php` to tune workers per environment:

```php
'production' => [
    'email-outbound' => ['processes' => 10, 'tries' => 168],
    'ai'             => ['processes' => 8,  'timeout' => 120],
    // ...
],
```

See [Architecture](architecture.md#queue-worker-pools-horizon) for what each queue does.

---

## Upgrading

### One-command update (recommended)

```bash
php artisan fusterai:update
```

This command checks GitHub for a new release, confirms with you, then:

1. Stashes any local changes
2. Pulls the latest code
3. Restores your local changes
4. Runs `composer install`
5. Runs migrations (`migrate`, never `migrate:fresh` — existing data is kept)
6. Clears and warms caches
7. Gracefully restarts Horizon (or queue workers if Horizon isn't installed)

```bash
php artisan fusterai:update --check   # Check for updates without applying
php artisan fusterai:update --force   # Non-interactive (CI/CD, scripts)
```

> Your `.env` is never modified by this command.

**Docker (Sail) users:** pull the latest code, then rebuild. The container runs migrations on start:

```bash
git pull origin main
./vendor/bin/sail up -d --build
```

### Manual upgrade

```bash
# 1. Pull latest code
git pull origin main

# 2. Install/update PHP dependencies
composer install --no-dev --optimize-autoloader

# 3. Run any new migrations
php artisan migrate --force

# 4. Rebuild the frontend
npm ci && npm run build

# 5. Clear and re-cache config/routes/views
php artisan optimize:clear
php artisan optimize

# 6. Restart queue workers (picks up code changes)
php artisan horizon:terminate
# Horizon restarts automatically if managed by Supervisor.

# 7. Restart the WebSocket server
php artisan reverb:restart
```

### Before upgrading production

Check the [commit log](https://github.com/aiandautomations/fusterai/commits/main) first. Commits prefixed `BREAKING:` or touching `database/migrations/` need extra care. Always back up your database:

```bash
pg_dump fusterai > fusterai_backup_$(date +%Y%m%d).sql
```
