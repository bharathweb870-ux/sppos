# Production Deployment Checklist - SPPOS

Do not deploy to production until staging tests pass and approval is given.

## 1. Pre-Deployment

- All staging tests passed.
- Real PayHere sandbox transaction completed and verified.
- Backup of production database created.
- Rollback plan documented.

## 2. Environment

- APP_ENV=production
- APP_DEBUG=false
- APP_URL=https://production-domain
- HTTPS enforced.
- Secrets not committed.
- .env not publicly accessible.

## 3. Configuration

- php artisan config:cache
- php artisan route:cache
- php artisan view:cache
- php artisan migrate --force (only after backup)
- php artisan storage:link

## 4. Services

- Cron: * * * * * cd /path && php artisan schedule:run
- Queue worker under supervisor.
- Redis recommended for cache/session/queue.

## 5. Security

- Strong database password.
- File permissions correct.
- Rate limiting active.
- Security headers active.

## 6. Post-Deployment

- Verify login.
- Verify POS checkout.
- Verify reports.
- Verify PayHere live only after explicit approval and credential switch.
- Monitor logs.

## 7. Do Not

- Do not use sandbox credentials in production.
- Do not run destructive migrations without backup.
- Do not change DNS without approval.
