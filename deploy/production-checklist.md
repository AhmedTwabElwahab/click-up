# Production Deployment & Hardening Checklist — ClickUp Core

## 1. Environment (`.env`)
- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL=https://your-domain.com`
- `DB_CONNECTION=mysql` + `DB_COLLATION=utf8mb4_unicode_ci`
- `LOG_CHANNEL=stack` + `LOG_STACK=buffered` + `LOG_LEVEL=warning`
- `QUEUE_CONNECTION=database`
- `BROADCAST_CONNECTION=reverb` + unique `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_SCHEME=https`, `REVERB_PORT=443`
- Configure `MAIL_MAILER=smtp` credentials for new workspace member password-setup invites.

## 2. Build & Optimize Commands
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan event:cache
```

## 3. Background Services
- Install `deploy/supervisor-clickup.conf` to supervise both `queue:work` and `reverb:start`.
- Proxy `/app` and `/apps` WebSocket paths through Nginx/Caddy to `127.0.0.1:8080` over TLS (`wss://`).
