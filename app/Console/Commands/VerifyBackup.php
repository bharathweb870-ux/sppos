<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class VerifyBackup extends Command
{
    protected $signature = 'pos:backup:verify {file : Backup .sql.gz file path}';

    protected $description = 'Check that a database backup file can be read and contains table definitions';

    public function handle(): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path)) {
            $this->error('Backup file not found: '.$path);

            return self::FAILURE;
        }

        $compressed = file_get_contents($path);
        $content = $compressed === false ? false : @gzdecode($compressed);

        if ($content === false || $content === '') {
            $this->error('Backup file is not a valid or readable gzip file.');

            return self::FAILURE;
        }

        $isSqlite = str_starts_with($content, 'SQLite format 3');
        $tableCount = preg_match_all('/CREATE TABLE/i', $content);

        if (! $isSqlite && $tableCount === 0) {
            $this->error('Backup file has no table definitions. It cannot be restored.');

            return self::FAILURE;
        }

        $this->info('Backup is valid: '.$path);
        $this->line($isSqlite ? 'Type: SQLite database' : 'Type: SQL dump');
        $this->line($isSqlite ? 'Size: '.number_format(strlen($content)).' bytes' : 'Tables found: '.$tableCount);

        return self::SUCCESS;
    }
}
