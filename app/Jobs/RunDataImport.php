<?php

namespace App\Jobs;

use App\Models\Organization;
use App\Models\SuperAdmin\DataImport;
use App\Models\SuperAdmin\DataImportRow;
use App\Support\Import\ImportException;
use App\Support\Import\PersonCreator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * Adds a checked file's students or teachers, a part at a time: about forty
 * seconds' worth a run, then the job queues itself again for the rest, so a
 * whole school never outlasts the worker's time limit (as SendMessagingCampaign).
 *
 * A line is marked added in the very save that adds its person, so a run cut
 * short and started again adds nobody twice. One line that fails is marked so,
 * with the reason, and the rest go on.
 */
class RunDataImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 110;

    /** Seconds of adding a run. */
    private const RUN_SECONDS = 40;

    public function __construct(public int $importId)
    {
    }

    public function handle(): void
    {
        // One run at a time for a file.
        $lock = Cache::lock('data-import:' . $this->importId, 120);
        if (!$lock->get()) {
            return;
        }

        try {
            $more = $this->run();
        } finally {
            $lock->release();
        }

        if ($more) {
            self::dispatch($this->importId);
        }
    }

    /** Adds a run's worth; whether there is more to add. */
    private function run(): bool
    {
        $import = DataImport::find($this->importId);
        if (!$import || !$import->working()) {
            return false;
        }

        $org = Organization::find($import->organization_id);
        if (!$org) {
            $import->update(['status' => 'done', 'finished_at' => now()]);
            return false;
        }

        $import->update(['status' => 'running', 'started_at' => $import->started_at ?? now()]);

        $started = microtime(true);
        $active  = (bool) $import->option('active', false);

        // In the file's order, so a class sorted by roll keeps that order.
        while ($row = $import->rows()->where('status', 'ready')->orderBy('id')->first()) {
            if (microtime(true) - $started > self::RUN_SECONDS) {
                return true;
            }

            $this->addRow($import, $org, $row, $active);
            $import->increment('done');
        }

        $import->update(['status' => 'done', 'finished_at' => now()]);

        // "Send now" was picked with Import.
        if ($import->welcome === 'queued') {
            SendImportWelcomes::dispatch($import->id);
        }

        return false;
    }

    private function addRow(DataImport $import, Organization $org, DataImportRow $row, bool $active): void
    {
        try {
            PersonCreator::add($import->kind, $org, $row->data ?? [], $active, function ($user) use ($row) {
                // Their details live in their own record now, and only there.
                $row->update([
                    'status' => 'added', 'user_id' => $user->id, 'raw' => null, 'edits' => null, 'data' => null,
                    'errors' => null, 'match_key' => null, 'second_key' => null,
                ]);
            });
        } catch (ImportException $e) {
            $status = $e->getMessage() === PersonCreator::ALREADY ? 'duplicate' : 'failed';
            $this->turnDown($row, $status, $e->getMessage());
        } catch (\Throwable $e) {
            logger()->error('import: a row was not added', ['import' => $import->id, 'row' => $row->id, 'error' => $e->getMessage()]);
            $this->turnDown($row, 'failed', 'This row could not be saved. Please check it and try again.');
        }
    }

    private function turnDown(DataImportRow $row, string $status, string $why): void
    {
        // Read again: what the failed save set on the model was rolled back.
        DataImportRow::whereKey($row->id)->where('status', 'ready')->update(['status' => $status, 'notes' => json_encode([$why])]);
    }
}
