<?php

namespace App\Http\Controllers\Contacts;

use App\Contacts\CsvFile;
use App\Contacts\EmailAddress;
use App\Contacts\ImportRunner;
use App\Enums\AuditAction;
use App\Enums\CustomFieldType;
use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\StartImportRequest;
use App\Http\Requests\Contacts\StoreImportRequest;
use App\Jobs\ProcessImport;
use App\Models\ContactList;
use App\Models\CustomField;
use App\Models\Import;
use App\Models\ImportError;
use App\Models\Tag;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    /** Usual names of the columns, as slugs. */
    private const GUESSES = [
        'email' => ['email', 'e_mail', 'mail', 'correo', 'correo_electronico', 'email_address', 'direccion_de_correo', 'direccion_de_correo_electronico'],
        'first_name' => ['first_name', 'firstname', 'nombre', 'nombres', 'name'],
        'last_name' => ['last_name', 'lastname', 'surname', 'apellido', 'apellidos'],
    ];

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        Gate::authorize('manageContacts', $currentTeam);

        return Inertia::render('contacts/imports/Index', [
            'imports' => Import::latest('id')->limit(50)->get()->map(fn (Import $import): array => [
                'id' => $import->id,
                'name' => $import->original_name,
                'status' => $import->status->label(),
                'rows' => $import->total_rows,
                'date' => $import->created_at->toISOString(),
            ]),
        ]);
    }

    public function store(StoreImportRequest $request, Team $currentTeam): RedirectResponse
    {
        $upload = $request->file('file');
        $content = CsvFile::toUtf8((string) $upload->get());

        // Images, spreadsheets and other binary files with a .csv name.
        if (str_contains($content, "\0")) {
            throw ValidationException::withMessages(['file' => __('We could not read the columns of the file.')]);
        }

        $delimiter = CsvFile::detectDelimiter($content);
        $path = "imports/{$currentTeam->id}/".Str::uuid().'.csv';

        $import = new Import([
            'user_id' => $request->user()->id,
            'status' => ImportStatus::Draft,
            'original_name' => Str::limit(basename($upload->getClientOriginalName()), 200),
            'path' => $path,
            'delimiter' => $delimiter,
            ...$this->inspect($content, $delimiter),
        ]);

        if (! ImportRunner::disk()->put($path, $content)) {
            throw new RuntimeException('Cannot store the import file.');
        }

        $import->save();

        return to_route('contacts.imports.show', [$currentTeam, $import]);
    }

    public function show(Team $currentTeam, Import $import): Response
    {
        Gate::authorize('manageContacts', $currentTeam);

        $fields = CustomField::orderBy('name')->get();
        $draft = $import->status === ImportStatus::Draft;

        return Inertia::render('contacts/imports/Show', [
            'import' => [
                'id' => $import->id,
                'name' => $import->original_name,
                'status' => $import->status->value,
                'statusLabel' => $import->status->label(),
                'columns' => $draft ? $import->columns : [],
                'sample' => $draft ? $import->sample : [],
                'total' => $import->total_rows,
                'processed' => $import->processed_rows,
                'created' => $import->created_count,
                'existing' => $import->existing_count,
                'suppressed' => $import->suppressed_count,
                'failed' => $import->failed_count,
                'updatedExisting' => $import->update_existing,
                'canResume' => $import->status === ImportStatus::Failed && $import->path !== null,
            ],
            'suggested' => $draft ? $this->suggest($import, $fields->mapWithKeys(fn (CustomField $field) => [
                CustomField::keyFor($field->name) => "field:{$field->key}",
            ])->all()) : [],
            'errors_sample' => ImportError::where('import_id', $import->id)->orderBy('id')->limit(20)->get()->map($this->describe(...)),
            'customFields' => $fields->map(fn (CustomField $field): array => ['key' => $field->key, 'name' => $field->name]),
            'lists' => $draft ? ContactList::orderBy('name')->get(['id', 'name']) : [],
            'tags' => $draft ? Tag::orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function start(StartImportRequest $request, Team $currentTeam, Import $import): RedirectResponse
    {
        DB::transaction(function () use ($request, $import): void {
            $locked = Import::whereKey($import->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->status !== ImportStatus::Draft, 409);

            $locked->update([
                'status' => ImportStatus::Processing,
                'mapping' => (object) $this->createFields($request->mapping(), $locked->columns),
                'contact_list_id' => $request->validated('list'),
                'tag_id' => $request->validated('tag'),
                'date_order' => $request->validated('date_order'),
                'update_existing' => $request->boolean('update_existing'),
                'consent_evidence' => $request->validated('consent_evidence'),
                // It has personal data and is no longer needed.
                'sample' => [],
            ]);
        });

        ProcessImport::dispatch($currentTeam->id, $import->id);
        $this->audit->record(AuditAction::ImportStarted, $currentTeam, properties: ['summary' => $import->original_name]);

        return to_route('contacts.imports.show', [$currentTeam, $import]);
    }

    public function resume(Team $currentTeam, Import $import): RedirectResponse
    {
        Gate::authorize('manageContacts', $currentTeam);

        $resumed = Import::whereKey($import->id)
            ->where('status', ImportStatus::Failed)
            ->whereNotNull('path')
            ->update(['status' => ImportStatus::Processing]);

        if ($resumed > 0) {
            ProcessImport::dispatch($currentTeam->id, $import->id);
        }

        return to_route('contacts.imports.show', [$currentTeam, $import]);
    }

    /** Contacts already imported are kept. */
    public function cancel(Team $currentTeam, Import $import): RedirectResponse
    {
        Gate::authorize('manageContacts', $currentTeam);

        $cancelled = Import::whereKey($import->id)
            ->whereIn('status', [ImportStatus::Draft, ImportStatus::Processing, ImportStatus::Failed])
            ->update(['status' => ImportStatus::Cancelled, 'sample' => '[]', 'finished_at' => now()]);

        if ($cancelled > 0) {
            $this->audit->record(AuditAction::ImportCancelled, $currentTeam, properties: ['summary' => $import->original_name]);
        }

        return to_route('contacts.imports.index', $currentTeam);
    }

    public function errors(Team $currentTeam, Import $import): StreamedResponse
    {
        Gate::authorize('manageContacts', $currentTeam);

        return response()->streamDownload(function () use ($import): void {
            echo "\xEF\xBB\xBF";
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                return;
            }

            fputcsv($output, [__('Row'), __('Email'), __('Problem')], ',', '"', '');

            foreach (ImportError::where('import_id', $import->id)->lazyById(1000) as $error) {
                ['row' => $row, 'email' => $email, 'problem' => $problem] = $this->describe($error);
                fputcsv($output, [$row, CsvFile::escapeFormula((string) $email), CsvFile::escapeFormula($problem)], ',', '"', '');
            }

            fclose($output);
        }, "import-{$import->id}-errors.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{row: int, email: string|null, problem: string} */
    private function describe(ImportError $error): array
    {
        return ['row' => $error->row_number, 'email' => $error->email, 'problem' => $error->reason->label($error->detail)];
    }

    /** @return array{columns: list<string>, sample: list<list<string>>, has_header: bool, byte_offset: int, total_rows: int} */
    private function inspect(string $content, string $delimiter): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'import');

        try {
            file_put_contents($path, $content);
            $csv = CsvFile::open($path, $delimiter);

            $first = $csv->row() ?? [];
            $hasHeader = collect($first)->every(fn (string $cell) => EmailAddress::normalize($cell) === null);
            $offset = $hasHeader ? $csv->position() : 0;
            $sample = [];
            $total = 0;

            if ($first === [] || count($first) > CsvFile::MAX_COLUMNS) {
                throw ValidationException::withMessages(['file' => __('We could not read the columns of the file.')]);
            }

            $csv->seek($offset);

            while (($row = $csv->row()) !== null) {
                $total++;

                if ($row !== [] && count($sample) < 5) {
                    $sample[] = array_map(fn (string $cell) => mb_substr($cell, 0, 100), array_slice($row, 0, count($first)));
                }
            }

            $csv->close();
        } finally {
            unlink($path);
        }

        if ($sample === []) {
            throw ValidationException::withMessages(['file' => __('The file has no contacts.')]);
        }

        $columns = [];

        foreach ($first as $index => $cell) {
            $columns[] = $hasHeader && $cell !== '' ? mb_substr($cell, 0, 100) : __('Column :number', ['number' => $index + 1]);
        }

        return ['columns' => $columns, 'sample' => $sample, 'has_header' => $hasHeader, 'byte_offset' => $offset, 'total_rows' => $total];
    }

    /**
     * @param  array<string, string>  $fields  Slug of the name => destination
     * @return list<string>
     */
    private function suggest(Import $import, array $fields): array
    {
        $used = [];

        return array_map(function (string $column) use ($fields, &$used): string {
            $slug = CustomField::keyFor($column);
            $target = $fields[$slug] ?? collect(self::GUESSES)->search(fn (array $names) => in_array($slug, $names, true));

            if (! is_string($target) || isset($used[$target])) {
                return '';
            }

            $used[$target] = true;

            return $target;
        }, $import->columns);
    }

    /**
     * Creates a text field for each column marked as "new".
     *
     * @param  array<int, string>  $mapping
     * @param  list<string>  $columns
     * @return array<int, string>
     */
    private function createFields(array $mapping, array $columns): array
    {
        foreach ($mapping as $column => $target) {
            if ($target !== 'new') {
                continue;
            }

            $name = $columns[$column];
            $key = CustomField::keyFor($name);
            $taken = $key === '' || CustomField::where('key', $key)->orWhereRaw('lower(name) = lower(?)', [$name])->exists();

            if ($taken || CustomField::count() >= 50) {
                throw ValidationException::withMessages(['mapping' => __('We could not create the field ":name". Choose an existing one.', ['name' => $name])]);
            }

            CustomField::create(['key' => $key, 'name' => $name, 'type' => CustomFieldType::Text]);
            $mapping[$column] = "field:{$key}";
        }

        return $mapping;
    }
}
