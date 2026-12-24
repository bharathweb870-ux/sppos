# SPPOS Backup and Restore Guide

## Backup

- Command: `php artisan pos:backup --keep=14`
- Scheduled daily at 02:00 (see routes/console.php).
- Covers database (SQL gzipped) stored in storage/app/backups.
- Uploaded files (product images, logos, documents) are on local disk under storage/app/public; back them up separately (rsync/tar) to the same backup target.
- Retention: 14 days by default.

## Verification

- Command: `php artisan pos:backup:verify --file=<path>` (weekly scheduled).

## Restore (test in separate environment first)

1. Place backup file in storage/app/backups.
2. Restore database: `gunzip -c file.sql.gz | mysql -u user -p db`.
3. Restore files: extract file archive into storage/app/public.
4. Run `php artisan config:clear && php artisan cache:clear && php artisan view:clear`.
5. Run `php artisan migrate --force` (only pending migrations).
6. Restart queue workers: `php artisan queue:restart`.
7. Verify login, POS, reports.

## Never overwrite production data during restore testing. Use a separate database and storage path.