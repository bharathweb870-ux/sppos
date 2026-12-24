# Staging Database Setup - SPPOS

## 1. Create Database

CREATE DATABASE saas_pos_staging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

## 2. Create User

CREATE USER 'staging_user'@'localhost' IDENTIFIED BY 'strong_password';
GRANT ALL PRIVILEGES ON saas_pos_staging.* TO 'staging_user'@'localhost';
FLUSH PRIVILEGES;

## 3. Run Migrations

php artisan migrate --force

## 4. Seed (optional)

If seeders are required for templates and business types:
php artisan db:seed --force

Note: Check seeder availability before running. Do not seed production data.

## 5. Storage Link

php artisan storage:link

## 6. Verify

- php artisan migrate:status
- Login with a platform admin account.
- Confirm 90 tables exist.
- Confirm 15 templates and 45 business types exist.
