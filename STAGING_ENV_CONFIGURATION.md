# Staging Environment Configuration - SPPOS

## 1. Application

APP_NAME="SaaS POS"
APP_ENV=staging
APP_KEY= (generate with php artisan key:generate)
APP_DEBUG=false
APP_URL=https://staging.example.com

## 2. Database

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=saas_pos_staging
DB_USERNAME=staging_user
DB_PASSWORD= (set a strong password)

## 3. Session, Cache, Queue

SESSION_DRIVER=database
SESSION_LIFETIME=120
CACHE_STORE=database
QUEUE_CONNECTION=database (or sync if no worker)

## 4. Mail

MAIL_MAILER=log (staging default) or configure SMTP.
MAIL_FROM_ADDRESS="no-reply@staging.example.com"
MAIL_FROM_NAME="SaaS POS"

## 5. Security

- Never commit .env.
- Use HTTPS.
- APP_DEBUG must be false.
- Do not use production database credentials.
- Do not use live PayHere credentials.

## 6. Platform Settings

Payment, mail, and SMS credentials are stored encrypted in platform_settings. Set them through Platform Admin UI, not .env.
For staging PayHere:
- payment_provider=payhere
- payment_environment=sandbox
- payment_api_key=merchant ID
- payment_secret=merchant secret
