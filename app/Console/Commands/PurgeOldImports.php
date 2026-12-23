<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin\DataImport;
use App\Models\SuperAdmin\DataImportRow;
use Illuminate\Console\Command;

/**
 * An imported file holds children's Aadhaar numbers and dates of birth, so it
 * is not kept: a file nobody finished importing goes after a week, and what is
 * left of a finished one (the lines that were not added) after the same. The
 * students and teachers themselves are not touched. Runs daily — see
 * routes/console.php.
 */
class PurgeOldImports extends Command
{
    protected $signature = 'imports:purge-old {--days=7 : Age in days beyond which an imported file\'s lines are deleted}';

    protected $description = 'Delete the lines of student / teacher files imported more than a week ago (the people added stay).';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $old    = DataImport::where('updated_at', '<', $cutoff)->pluck('id');

        // A PDF or photos never read to the end: its files go too.
        DataImport::whereIn('id', $old)->where('status', 'reading')->each(fn ($i) => $i->forgetFiles());

        $lines = 0;
        foreach ($old->chunk(100) as $ids) {
            $lines += DataImportRow::whereIn('data_import_id', $ids)->delete();
            DataImport::whereIn('id', $ids)->delete();
        }

        $this->info("Purged {$old->count()} import(s), {$lines} line(s).");

        return self::SUCCESS;
    }
}
