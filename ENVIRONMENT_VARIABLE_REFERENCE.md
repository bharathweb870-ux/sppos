# SPPOS Environment Variable Reference

## Application
- APP_NAME, APP_ENV, APP_KEY, APP_DEBUG, APP_URL, APP_LOCALE, APP_FALLBACK_LOCALE.

## Database
- DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD.

## Session/Cache/Queue
- SESSION_DRIVER, SESSION_LIFETIME, CACHE_STORE, QUEUE_CONNECTION.

## Mail (platform settings override; these are Laravel defaults)
- MAIL_MAILER, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, MAIL_FROM_NAME.

## Filesystem
- FILESYSTEM_DISK, AWS_* for S3.

## Platform credentials are stored encrypted in platform_settings table, not in .env (payment/mail/sms). Set via Platform Admin UI.