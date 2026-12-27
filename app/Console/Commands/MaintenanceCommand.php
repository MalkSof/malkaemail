<?php

namespace App\Console\Commands;

use App\Contacts\ImportRunner;
use App\Enums\ImportStatus;
use App\Jobs\ProcessImport;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Works across companies, so it uses the query builder with explicit filters.
 */
class MaintenanceCommand extends Command
{
    protected $signature = 'malka:maintenance';

    protected $description = 'Resume stuck imports and erase files, errors and data of deleted companies';

    /** In deletion order. The rest disappears in cascade. */
    private const TABLES = ['email_events', 'campaigns', 'daily_usage', 'contacts', 'contact_lists', 'tags', 'segments', 'custom_fields', 'imports', 'suppressions', 'templates', 'media'];

    public function handle(): int
    {
        // Covers a worker that died or a queue that was lost.
        DB::table('imports')
            ->where('status', ImportStatus::Processing->value)
            ->where('updated_at', '<', now()->subMinutes(5))
            ->get(['id', 'team_id'])
            ->each(fn (object $import) => ProcessImport::dispatch($import->team_id, $import->id));

        $this->deleteFiles();

        DB::table('import_errors')
            ->whereIn('import_id', DB::table('imports')->where('created_at', '<', now()->subDays(30))->select('id'))
            ->delete();

        $this->rotateEvents();
        $this->eraseDeletedCompanies();

        return self::SUCCESS;
    }

    /** Finished imports do not need the file, nor the sample. Abandoned ones expire after a week. */
    private function deleteFiles(): void
    {
        DB::table('imports')
            ->whereNotNull('path')
            ->where(fn ($query) => $query
                ->whereIn('status', [ImportStatus::Completed->value, ImportStatus::Cancelled->value])
                ->orWhere(fn ($query) => $query
                    ->whereIn('status', [ImportStatus::Draft->value, ImportStatus::Failed->value])
                    ->where('updated_at', '<', now()->subWeek())))
            ->get(['id', 'path', 'status'])
            ->each(function (object $import): void {
                ImportRunner::disk()->delete($import->path);
                DB::table('imports')->where('id', $import->id)->update([
                    'path' => null,
                    'sample' => '[]',
                    'status' => $import->status === ImportStatus::Completed->value ? $import->status : ImportStatus::Cancelled->value,
                ]);
            });
    }

    /** One partition per month: creates the next ones and drops the old ones. */
    private function rotateEvents(): void
    {
        for ($i = 0; $i <= 2; $i++) {
            $month = now('UTC')->startOfMonth()->addMonths($i);
            $name = 'email_events_'.$month->format('Y_m');

            // Fails if the default partition already has rows of that month.
            if (! Schema::hasTable($name) && ! DB::table('email_events_default')->whereBetween('occurred_at', [$month, $month->endOfMonth()])->exists()) {
                DB::statement(sprintf(
                    "CREATE TABLE %s PARTITION OF email_events FOR VALUES FROM ('%s') TO ('%s')",
                    $name, $month->toDateString(), $month->addMonth()->toDateString(),
                ));
            }
        }

        $limit = now('UTC')->startOfMonth()->subMonths(max(1, config()->integer('malka.events_months')));

        foreach (Schema::getTables(schema: 'public') as $table) {
            if (preg_match('/\Aemail_events_(\d{4}_\d{2})\z/', $table['name'], $match) === 1 && $match[1] < $limit->format('Y_m')) {
                Schema::drop($table['name']);
            }
        }

        DB::table('email_events_default')->where('occurred_at', '<', $limit)->delete();
    }

    private function eraseDeletedCompanies(): void
    {
        foreach (DB::table('teams')->whereNotNull('deleted_at')->pluck('id') as $teamId) {
            DB::table('imports')->where('team_id', $teamId)->whereNotNull('path')->pluck('path')
                ->each(fn (string $path) => ImportRunner::disk()->delete($path));

            DB::table('media')->where('team_id', $teamId)->pluck('file')
                ->each(fn (string $file) => Media::disk()->delete("media/{$file}"));

            foreach (self::TABLES as $table) {
                DB::table($table)->where('team_id', $teamId)->delete();
            }
        }
    }
}
