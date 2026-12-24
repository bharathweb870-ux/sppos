# SPPOS Queue and Scheduler Guide

## Queue

- Driver: database (QUEUE_CONNECTION=database). Use Redis for scale.
- Worker start: `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`.
- Restart after deploy: `php artisan queue:restart`.
- Failed jobs: `php artisan queue:failed`, retry with `php artisan queue:retry all`.
- Retry config: jobs use 3 tries by default; tune per job.

## Scheduler

- Cron entry: `* * * * * cd /path && php artisan schedule:run`.
- Tasks: daily backup at 02:00, weekly backup verification Monday 03:00.
- View tasks: `php artisan schedule:list`.
- Add new tasks in routes/console.php (Laravel 12 style).