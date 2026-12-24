# SPPOS Production Deployment Guide

## Requirements

- PHP 8.2+ with extensions: BCMath, PDO, MySQL, OpenSSL, Mbstring, Tokenizer, XML, Ctype, JSON, Fileinfo.
- MySQL 8+ or MariaDB 10.6+.
- Composer 2.
- Node 18+ and npm.
- Web server: Nginx or Apache with mod_rewrite.
- SSL certificate (HTTPS required).
- Cron access for scheduler.
- Queue worker process (supervisor/systemd).

## Steps

1. Clone or upload project.
2. Run `composer install --no-dev --optimize-autoloader`.
3. Run `npm ci && npm run build`.
4. Copy `.env.example` to `.env` and set values (see ENVIRONMENT_VARIABLE_REFERENCE.md).
5. Run `php artisan key:generate`.
6. Run `php artisan migrate --force`.
7. Run `php artisan storage:link`.
8. Set permissions: `storage/` and `bootstrap/cache/` writable by web user.
9. Configure web server document root to `public/`.
10. Set up cron: `* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1`.
11. Start queue worker: `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` under supervisor.
12. Verify: `php artisan schedule:list`, `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache`.

## Notes

- Use Redis for cache/session/queue in production for scale.
- Keep APP_DEBUG=false.
- Do not commit .env.