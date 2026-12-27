<?php

namespace App\Contacts;

use App\Enums\ImportErrorReason;
use App\Enums\ImportStatus;
use App\Models\ContactList;
use App\Models\CustomField;
use App\Models\Import;
use App\Models\ImportError;
use App\Models\Suppression;
use App\Models\Tag;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Imports a CSV in batches.
 *
 * Each batch saves its contacts and its position in the file in the same
 * transaction, so an import can stop at any point and continue without
 * repeating or skipping rows.
 *
 * @phpstan-type ImportedContact array{email: string, email_hash: string, first_name: string|null, last_name: string|null, fields: array<string, string|int|float|bool>, row: int, error: array{ImportErrorReason, string|null}|null}
 */
class ImportRunner
{
    private const BATCH = 500;

    /** Errors stored per import. The counters always include all of them. */
    public const MAX_ERRORS = 5000;

    /** Returns true when there is nothing left to do. */
    public function run(int $importId, float $maxSeconds): bool
    {
        $import = Import::find($importId);

        if ($import === null || $import->status !== ImportStatus::Processing || $import->path === null) {
            return true;
        }

        $local = $this->download($import->path);
        $deadline = microtime(true) + $maxSeconds;

        try {
            $csv = CsvFile::open($local, $import->delimiter);
            $fields = CustomField::all()->keyBy('key');

            do {
                $finished = DB::transaction(fn () => $this->batch($importId, $csv, $fields), attempts: 3);
            } while (! $finished && microtime(true) < $deadline);

            $csv->close();
        } finally {
            unlink($local);
        }

        return $finished;
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config()->string('filesystems.default'));
    }

    /** @param Collection<string, CustomField> $fields */
    private function batch(int $importId, CsvFile $csv, Collection $fields): bool
    {
        // The lock makes two workers with the same import take turns.
        $import = Import::whereKey($importId)->lockForUpdate()->firstOrFail();

        if ($import->status !== ImportStatus::Processing) {
            return true;
        }

        $csv->seek($import->byte_offset);
        $rowNumber = $import->processed_rows + ($import->has_header ? 1 : 0);
        $contacts = [];
        $errors = [];
        $read = 0;
        $row = [];

        while ($read < self::BATCH && ($row = $csv->row()) !== null) {
            $read++;
            $rowNumber++;

            if ($row === []) {
                continue;
            }

            $contact = $this->parse($row, $rowNumber, $import, $fields);

            if ($contact['error'] !== null) {
                $errors[] = [$rowNumber, $contact['email'], ...$contact['error']];
            } elseif (isset($contacts[$contact['email']])) {
                $errors[] = [$rowNumber, $contact['email'], ImportErrorReason::Duplicate, null];
            } else {
                $contacts[$contact['email']] = $contact;
            }
        }

        $contacts = $this->withoutKnown($import, $contacts, $errors);
        [$created, $existing] = $this->save($import, $contacts);
        $this->saveErrors($import, $errors);

        $suppressed = count(array_filter($errors, fn (array $error) => $error[2] === ImportErrorReason::Suppressed));

        $import->forceFill([
            'byte_offset' => $csv->position(),
            'processed_rows' => $import->processed_rows + $read,
            'created_count' => $import->created_count + $created,
            'existing_count' => $import->existing_count + $existing,
            'suppressed_count' => $import->suppressed_count + $suppressed,
            'failed_count' => $import->failed_count + count($errors) - $suppressed,
            ...($row === null ? ['status' => ImportStatus::Completed, 'finished_at' => now()] : []),
        ])->save();

        return $row === null;
    }

    /**
     * @param  list<string>  $row
     * @param  Collection<string, CustomField>  $fields
     * @return ImportedContact
     */
    private function parse(array $row, int $rowNumber, Import $import, Collection $fields): array
    {
        $contact = ['email' => '', 'email_hash' => '', 'first_name' => null, 'last_name' => null, 'fields' => [], 'row' => $rowNumber, 'error' => null];

        foreach ($import->mapping as $column => $target) {
            $value = $row[$column] ?? '';

            if ($target === 'email') {
                $email = EmailAddress::normalize($value);
                $contact['email'] = $email ?? mb_substr($value, 0, 254);
                $contact['error'] = $email === null ? [ImportErrorReason::InvalidEmail, null] : $contact['error'];
            } elseif ($value === '') {
                continue;
            } elseif ($target === 'first_name' || $target === 'last_name') {
                $contact[$target] = mb_substr($value, 0, 100);
            } elseif (($field = $fields->get(substr($target, 6))) !== null) {
                $parsed = $field->type->parse($value, $import->date_order);

                if ($parsed === null) {
                    $contact['error'] ??= [ImportErrorReason::InvalidValue, $field->name];
                } else {
                    $contact['fields'][$field->key] = $parsed;
                }
            }
        }

        $contact['email_hash'] = EmailAddress::hash($contact['email']);

        return $contact;
    }

    /**
     * Leaves out suppressed addresses and those already seen in this file.
     *
     * @param  array<string, ImportedContact>  $contacts
     * @param  list<array{int, string, ImportErrorReason, string|null}>  $errors
     * @return array<string, ImportedContact>
     */
    private function withoutKnown(Import $import, array $contacts, array &$errors): array
    {
        $suppressed = Suppression::whereIn('email_hash', array_column($contacts, 'email_hash'))->pluck('email_hash')->flip();
        $repeated = DB::table('consents')
            ->join('contacts', 'contacts.id', '=', 'consents.contact_id')
            ->where('consents.import_id', $import->id)
            ->whereIn('contacts.email', array_keys($contacts))
            ->where('contacts.team_id', $import->team_id)
            ->pluck('contacts.email')
            ->flip();

        foreach ($contacts as $email => $contact) {
            $reason = match (true) {
                $suppressed->has($contact['email_hash']) => ImportErrorReason::Suppressed,
                $repeated->has($email) => ImportErrorReason::Duplicate,
                default => null,
            };

            if ($reason !== null) {
                $errors[] = [$contact['row'], $contact['email'], $reason, null];
                unset($contacts[$email]);
            }
        }

        return $contacts;
    }

    /**
     * @param  array<string, ImportedContact>  $contacts
     * @return array{int, int} Created and existing
     */
    private function save(Import $import, array $contacts): array
    {
        if ($contacts === []) {
            return [0, 0];
        }

        // Same order in every import, so two of them cannot block each other.
        ksort($contacts, SORT_STRING);
        $rows = array_map(fn (array $contact) => [...$contact, 'fields' => (object) $contact['fields']], array_values($contacts));

        // The SET that changes nothing makes RETURNING include existing contacts.
        $update = $import->update_existing
            ? 'first_name = COALESCE(excluded.first_name, contacts.first_name),
               last_name = COALESCE(excluded.last_name, contacts.last_name),
               fields = contacts.fields || excluded.fields,
               updated_at = excluded.updated_at'
            : 'updated_at = contacts.updated_at';

        $saved = DB::select(
            "INSERT INTO contacts (team_id, email, email_hash, first_name, last_name, fields, created_at, updated_at)
            SELECT ?, r.email, r.email_hash, r.first_name, r.last_name, r.fields, ?, ?
            FROM jsonb_to_recordset(?::jsonb) AS r (email text, email_hash text, first_name text, last_name text, fields jsonb)
            ON CONFLICT (team_id, email) DO UPDATE SET {$update}
            RETURNING id, (xmax = 0) AS created",
            [$import->team_id, now(), now(), json_encode($rows, JSON_THROW_ON_ERROR)],
        );
        $ids = array_column($saved, 'id');

        DB::table('consents')->insert(array_map(fn (int $id) => [
            'team_id' => $import->team_id, 'contact_id' => $id, 'import_id' => $import->id, 'user_id' => $import->user_id,
            'type' => 'granted', 'source' => 'import', 'created_at' => now(),
        ], $ids));

        // The list or the tag may have been deleted meanwhile.
        if ($import->contact_list_id !== null && ContactList::whereKey($import->contact_list_id)->exists()) {
            $this->attach('contact_list_members', 'contact_list_id', $import->contact_list_id, $import->team_id, $ids);
        }

        if ($import->tag_id !== null && Tag::whereKey($import->tag_id)->exists()) {
            $this->attach('contact_tag', 'tag_id', $import->tag_id, $import->team_id, $ids);
        }

        $created = count(array_filter(array_column($saved, 'created')));

        return [$created, count($ids) - $created];
    }

    /** @param list<int> $contactIds */
    private function attach(string $table, string $column, int $id, int $teamId, array $contactIds): void
    {
        DB::table($table)->insertOrIgnore(array_map(
            fn (int $contactId) => ['team_id' => $teamId, $column => $id, 'contact_id' => $contactId],
            $contactIds,
        ));
    }

    /** @param list<array{int, string, ImportErrorReason, string|null}> $errors */
    private function saveErrors(Import $import, array $errors): void
    {
        $room = self::MAX_ERRORS - $import->failed_count - $import->suppressed_count;

        ImportError::insert(array_map(fn (array $error) => [
            'team_id' => $import->team_id, 'import_id' => $import->id,
            'row_number' => $error[0], 'email' => $error[1], 'reason' => $error[2]->value, 'detail' => $error[3],
        ], array_slice($errors, 0, max(0, $room))));
    }

    /** Remote disks cannot jump to a position, so the file is copied first. */
    private function download(string $path): string
    {
        $source = self::disk()->readStream($path) ?? throw new RuntimeException('The import file is missing.');
        $local = (string) tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($local, $source);
        fclose($source);

        return $local;
    }
}
