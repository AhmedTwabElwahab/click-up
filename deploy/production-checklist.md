# Production Deployment & Hardening Checklist — ClickUp Core (Shared Hosting Ready)

## 1. Environment (`.env`)
- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL=https://your-domain.com`
- `DB_CONNECTION=mysql` + `DB_COLLATION=utf8mb4_unicode_ci`
- `LOG_CHANNEL=stack` + `LOG_STACK=buffered` + `LOG_LEVEL=warning`
- `QUEUE_CONNECTION=sync` (Zero queue worker required; Activity Log uses Laravel 11 `defer()` post-response callbacks)
- `BROADCAST_CONNECTION=null` (Zero WebSocket daemon required; UI sync uses Alpine.js 7s Smart Delta-Polling via `GET /lists/{list}/sync`)
- Configure `MAIL_MAILER=smtp` credentials for new workspace member password-setup invites.

## 2. Build & Optimize Commands
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan event:cache
```

## 3. Shared Hosting / Standard PHP-FPM Runtime
- Point the web root (`DocumentRoot`) to `public/`.
- **Zero background daemons needed**: no `queue:work`, no `reverb:start`, no Supervisor, no WebSocket proxy.
- Standard Apache/Nginx + PHP-FPM executes `defer()` Activity Log persistence automatically after flushing each HTTP response.
