<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Periodic MySQL backup (gzip) into storage/app/backups, keeping the last N days.
 * Copy the folder to external storage (S3 / another server) for real disaster recovery.
 */
class BackupDatabase extends Command
{
    protected $signature = 'app:backup-database {--keep= : Days to keep (default BACKUP_KEEP_DAYS)}';

    protected $description = 'Dump the database to storage/app/backups';

    public function handle(): int
    {
        $config = config('database.connections.' . config('database.default'));

        if (($config['driver'] ?? null) !== 'mysql' && ($config['driver'] ?? null) !== 'mariadb') {
            $this->error('Backup supports MySQL / MariaDB only.');
            return self::FAILURE;
        }

        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $file = $dir . '/' . $config['database'] . '_' . now()->format('Y-m-d_His') . '.sql';

        $process = new Process([
            env('MYSQLDUMP_PATH', 'mysqldump'),
            '--host=' . $config['host'],
            '--port=' . $config['port'],
            '--user=' . $config['username'],
            '--single-transaction',
            '--routines',
            '--result-file=' . $file,
            $config['database'],
        ], null, ['MYSQL_PWD' => (string) $config['password']]);
        $process->setTimeout(3600)->run();

        if (! $process->isSuccessful()) {
            $this->error('Backup failed: ' . $process->getErrorOutput());
            return self::FAILURE;
        }

        file_put_contents($file . '.gz', gzencode(file_get_contents($file), 9));
        unlink($file);

        $keep = (int) ($this->option('keep') ?: env('BACKUP_KEEP_DAYS', 14));
        foreach (File::files($dir) as $old) {
            if ($old->getMTime() < now()->subDays($keep)->getTimestamp()) {
                File::delete($old->getPathname());
            }
        }

        $this->info('Backup saved: ' . $file . '.gz');

        return self::SUCCESS;
    }
}
