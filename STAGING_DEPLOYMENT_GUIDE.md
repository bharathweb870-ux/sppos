# Staging Deployment Guide - SPPOS

## 1. Purpose

Deploy the existing application to a separate staging environment for testing. Do not deploy to production.

## 2. Requirements

- PHP 8.2 or newer.
- PHP extensions: BCMath, PDO, pdo_mysql, OpenSSL, Mbstring, Tokenizer, XML, Ctype, JSON, Fileinfo, Curl.
- MySQL 8.0+ or MariaDB 10.6+.
- Composer 2.
- Node.js 18+ and npm.
- Web server: Apache with mod_rewrite or Nginx.
- HTTPS (required for PayHere notify).
- Cron access.
- Queue worker process (supervisor or systemd) if using queue driver.

## 3. Hosting Directory Structure

- Upload project to a folder outside the web root.
- Set document root to the `public` folder.
- Keep `.env` outside public access.
- Ensure `storage/` and `bootstrap/cache/` are writable by the web user.

## 4. Deployment Steps

1. Upload or clone the project.
2. Run:
   composer install --no-dev --optimize-autoloader
3. Run:
   npm ci
   npm run build
4. Copy `.env.example` to `.env`.
5. Set `.env` values for staging (see STAGING_ENV_CONFIGURATION.md).
6. Run:
   php artisan key:generate
7. Create the staging database.
8. Run:
   php artisan migrate --force
9. Run:
   php artisan storage:link
10. Set permissions:
    chmod -R 775 storage bootstrap/cache
11. Configure web server document root to `public/`.
12. Set cron:
    * * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
13. Start queue worker:
    php artisan queue:work --sleep=3 --tries=3 --max-time=3600
14. Cache config:
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache

## 5. PayHere Staging Setup

- Use sandbox credentials only.
- Set APP_URL to the HTTPS staging URL.
- Ensure notify URL is publicly reachable.
- Configure platform payment settings in Platform Admin UI.

## 6. Backup

- Test backup:
  php artisan pos:backup --keep=14
- Verify:
  php artisan pos:backup:verify --file=<path>

## 7. Rollback

1. Restore database from backup.
2. Restore storage files.
3. Revert code to previous release.
4. Run php artisan config:clear && php artisan cache:clear && php artisan view:clear.
5. Restart queue workers.

## 8. Hosting Limitations

- Shared hosting may not support queue workers, cron, or long-running processes.
- If queue workers are unavailable, use QUEUE_CONNECTION=sync for staging only.
- If cron is unavailable, backups must be run manually.
- Ensure PHP version and extensions are available on the host.
