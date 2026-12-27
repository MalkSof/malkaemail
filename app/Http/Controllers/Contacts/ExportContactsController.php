<?php

namespace App\Http\Controllers\Contacts;

use App\Contacts\ContactFilter;
use App\Contacts\CsvFile;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\FilterContactsRequest;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportContactsController extends Controller
{
    public function __invoke(FilterContactsRequest $request, Team $currentTeam, ContactFilter $filter, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('exportContacts', $currentTeam);

        $query = $filter->query($request->validated());
        $fields = CustomField::orderBy('name')->get();

        $audit->record(AuditAction::ContactsExported, $currentTeam, properties: [
            'summary' => (string) $query->count(),
            'filters' => array_filter($request->validated()),
        ]);

        // The standard asks for the user and the date in the exported file.
        $name = 'contacts-'.now()->format('Ymd-Hi')."-user{$request->user()->id}.csv";

        return response()->streamDownload(function () use ($query, $fields): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                return;
            }

            $write = fn (array $cells) => fputcsv($output, array_map(fn (mixed $cell) => CsvFile::escapeFormula((string) $cell), $cells), ',', '"', '');

            // Excel needs the BOM to read accents.
            fwrite($output, "\xEF\xBB\xBF");
            $write([__('Email'), __('First name'), __('Last name'), ...$fields->pluck('name'), __('Lists'), __('Tags'), __('Status'), __('Date added')]);

            $query->with(['lists:id,name', 'tags:id,name', 'suppression'])
                ->lazyById(1000)
                ->each(fn (Contact $contact) => $write([
                    $contact->email,
                    $contact->first_name,
                    $contact->last_name,
                    ...$fields->map(fn (CustomField $field) => match ($value = $contact->fields[$field->key] ?? null) {
                        true => '1',
                        false => '0',
                        default => $value,
                    }),
                    $contact->lists->pluck('name')->implode(', '),
                    $contact->tags->pluck('name')->implode(', '),
                    $contact->suppression?->reason->label() ?? __('Active'),
                    $contact->created_at->toDateString(),
                ]));

            fclose($output);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
