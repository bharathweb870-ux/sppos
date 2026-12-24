<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class BackupDatabase extends Command
{
    protected $signature = 'pos:backup
        {--output= : Backup file path (default: storage/app/backups/pos-YYYYmmdd-His.sql.gz)}
        {--keep=14 : Number of recent backups to keep in storage/app/backups}
        {--binary= : Path to mysqldump (default: DB_DUMP_BINARY or auto-detected)}';

    protected $description = 'Create a compressed database backup in storage/app/backups';

    public function handle(): int
    {
        $connection = (string) config('database.default');
        $config = (array) config("database.connections.{$connection}", []);
        $driver = (string) ($config['driver'] ?? $connection);

        $directory = storage_path('app/backups');
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $output = (string) ($this->option('output') ?: $directory.DIRECTORY_SEPARATOR.'pos-'.now()->format('Ymd-His').'.sql.gz');
        $outputDir = dirname($output);
        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0750, true);
        }

        try {
            $sql = match ($driver) {
                'sqlite' => $this->sqliteDump($config),
                'mysql', 'mariadb' => $this->mysqlDump($config),
                default => throw new \RuntimeException('Unsupported database driver: '.$driver),
            };
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (trim($sql) === '') {
            $this->error('The database dump is empty. Backup not written.');

            return self::FAILURE;
        }

        $compressed = gzencode($sql, 6);
        if ($compressed === false || file_put_contents($output, $compressed) === false) {
            $this->error('Could not write the backup file: '.$output);

            return self::FAILURE;
        }

        $this->prune($directory, max(0, (int) $this->option('keep')));

        $this->info('Database backup created: '.$output);
        $this->line('Size: '.number_format(strlen($compressed)).' bytes');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sqliteDump(array $config): string
    {
        $database = (string) ($config['database'] ?? '');

        if ($database === '' || $database === ':memory:' || ! is_file($database)) {
            throw new \RuntimeException('SQLite database file not found: '.$database);
        }

        return (string) file_get_contents($database);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function mysqlDump(array $config): string
    {
        $binary = $this->resolveMysqlDumpBinary();

        if ($binary === null) {
            throw new \RuntimeException('mysqldump not found. Set DB_DUMP_BINARY or pass --binary.');
        }

        $args = [
            $binary,
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? 3306),
            '--user='.($config['username'] ?? 'root'),
            '--single-transaction',
            '--routines',
            '--default-character-set='.($config['charset'] ?? 'utf8mb4'),
            (string) ($config['database'] ?? ''),
        ];

        $env = [];
        if (! empty($config['password'])) {
            $env['MYSQL_PWD'] = (string) $config['password'];
        }

        $process = new Process($args, base_path(), $env, null, 300);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException('mysqldump failed: '.trim($process->getErrorOutput()));
        }

        return $process->getOutput();
    }

    private function resolveMysqlDumpBinary(): ?string
    {
        $explicit = (string) ($this->option('binary') ?: env('DB_DUMP_BINARY', ''));
        if ($explicit !== '') {
            return $explicit;
        }

        $suffix = DIRECTORY_SEPARATOR === '\\' ? '.exe' : '';
        $candidates = [
            dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'mysql'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'mysqldump'.$suffix,
            '/usr/bin/mysqldump',
            '/usr/local/bin/mysqldump',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function prune(string $directory, int $keep): void
    {
        if ($keep <= 0) {
            return;
        }

        $files = glob($directory.DIRECTORY_SEPARATOR.'pos-*.sql.gz') ?: [];
        rsort($files);

        foreach (array_slice($files, $keep) as $oldFile) {
            @unlink($oldFile);
        }
    }
}
