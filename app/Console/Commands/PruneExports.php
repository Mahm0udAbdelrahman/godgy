<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes ledger CSV exports older than a day. They sit on the public disk,
 * so they must not stay downloadable forever.
 */
class PruneExports extends Command
{
    protected $signature = 'app:prune-exports {--hours=24 : Delete exports older than this}';

    protected $description = 'Delete old ledger CSV exports from the public disk';

    public function handle(): int
    {
        $disk    = Storage::disk('public');
        $cutoff  = now()->subHours((int) $this->option('hours'))->getTimestamp();
        $deleted = 0;

        foreach ($disk->files('exports') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }

        $this->info("Deleted {$deleted} export(s).");

        return self::SUCCESS;
    }
}
