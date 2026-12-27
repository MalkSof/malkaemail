<?php

use App\Contacts\ImportRunner;
use App\Contacts\Suppressions;
use App\Enums\ImportStatus;
use App\Enums\SuppressionReason;
use App\Enums\TeamRole;
use App\Jobs\ProcessImport;
use App\Models\Consent;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\CustomField;
use App\Models\Import;
use App\Models\ImportError;
use App\Models\Suppression;
use App\Models\Tag;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->create();
    $this->team = $this->owner->currentTeam;
    $this->actingAs($this->owner);
});

function uploadCsv(Team $team, string $content): Import
{
    test()->post(route('contacts.imports.store', $team), ['file' => UploadedFile::fake()->createWithContent('people.csv', $content)])->assertSessionHasNoErrors();

    return within($team, fn () => Import::latest('id')->first());
}

function startImport(Team $team, Import $import, array $input): Import
{
    test()->post(route('contacts.imports.start', [$team, $import]), $input + [
        'date_order' => 'dmy', 'consent' => true, 'consent_evidence' => 'Bought in the store',
    ])->assertSessionHasNoErrors();

    return within($team, fn () => $import->fresh());
}

it('imports a spreadsheet saved in Spanish with Windows encoding', function () {
    within($this->team, fn () => CustomField::create(['key' => 'birthday', 'name' => 'Cumpleaños', 'type' => 'date']));
    $csv = mb_convert_encoding("Correo electrónico;Nombre;Apellido;Cumpleaños;Ciudad\r\nANA@example.com;Ana;Núñez;1/5/1990;Córdoba\r\n", 'Windows-1252', 'UTF-8');

    $import = uploadCsv($this->team, $csv);

    $this->get(route('contacts.imports.show', [$this->team, $import]))->assertInertia(fn ($page) => $page
        ->where('suggested', ['email', 'first_name', 'last_name', 'field:birthday', ''])
        ->where('import.sample.0.2', 'Núñez'));

    $import = startImport($this->team, $import, ['mapping' => ['email', 'first_name', 'last_name', 'field:birthday', 'new']]);

    expect($import->status)->toBe(ImportStatus::Completed)->and($import->created_count)->toBe(1)->and($import->sample)->toBe([]);
    within($this->team, function () use ($import) {
        $contact = Contact::sole();
        expect($contact->only('email', 'first_name', 'last_name'))->toBe(['email' => 'ana@example.com', 'first_name' => 'Ana', 'last_name' => 'Núñez'])
            ->and($contact->fields)->toEqual(['birthday' => '1990-05-01', 'ciudad' => 'Córdoba'])
            ->and(Consent::sole()->import_id)->toBe($import->id);
    });
});

it('reads other formats', function (string $csv) {
    $import = startImport($this->team, uploadCsv($this->team, $csv), ['mapping' => ['email', 'first_name']]);

    expect($import->created_count)->toBe(2);
    within($this->team, fn () => expect(Contact::where('email', 'a@example.com')->value('first_name'))->toBe('Zoë'));
})->with([
    'UTF-8 with BOM' => ["\xEF\xBB\xBFemail,name\na@example.com,Zoë\nb@example.com,B\n"],
    'UTF-16 with tabs' => ["\xFF\xFE".mb_convert_encoding("email\tname\na@example.com\tZoë\nb@example.com\tB", 'UTF-16LE', 'UTF-8')],
    'without header' => ["a@example.com,Zoë\nb@example.com,B"],
    'blank lines and invisible characters' => ["email,name\n\n\u{200B}a@example.com,\u{00A0}Zoë\x07\n,\nb@example.com,B\n\n"],
]);

it('reports each problem with its row', function () {
    within($this->team, function () {
        CustomField::create(['key' => 'age', 'name' => 'Age', 'type' => 'number']);
        app(Suppressions::class)->add('gone@example.com', SuppressionReason::Unsubscribed);
    });
    $csv = "email,age\nok@example.com,3\nnope,1\nOK@example.com,4\ngone@example.com,5\nbad@example.com,old\n";

    $import = startImport($this->team, uploadCsv($this->team, $csv), ['mapping' => ['email', 'field:age']]);

    expect([$import->created_count, $import->suppressed_count, $import->failed_count, $import->processed_rows])->toBe([1, 1, 3, 5]);
    within($this->team, function () {
        expect(ImportError::orderBy('row_number')->get()->map(fn ($error) => [$error->row_number, $error->reason->value])->all())
            ->toBe([[3, 'invalid_email'], [4, 'duplicate'], [5, 'suppressed'], [6, 'invalid_value']])
            ->and(Contact::pluck('email')->all())->toBe(['ok@example.com'])
            ->and(Contact::sole()->fields)->toBe(['age' => 3]);
    });

    $csv = $this->get(route('contacts.imports.errors', [$this->team, $import]))->streamedContent();
    expect($csv)->toContain('gone@example.com');
});

it('does not bring back unsubscribed people', function () {
    $contact = within($this->team, fn () => Contact::factory()->create(['email' => 'ana@example.com', 'first_name' => 'Ana']));
    $this->post(route('contacts.unsubscribe', [$this->team, $contact]));

    startImport($this->team, uploadCsv($this->team, "email,name\nana@example.com,Changed\n"), ['mapping' => ['email', 'first_name'], 'update_existing' => true]);

    within($this->team, fn () => expect(Contact::sole()->first_name)->toBe('Ana')
        ->and(Contact::query()->mailable()->count())->toBe(0)
        ->and(Consent::latest('id')->first()->type)->toBe('withdrawn'));
});

it('updates existing contacts only when asked, and never erases data', function (bool $update, string $name, array $fields) {
    [$list, $tag] = within($this->team, function () {
        CustomField::create(['key' => 'city', 'name' => 'City', 'type' => 'text']);
        Contact::factory()->create(['email' => 'ana@example.com', 'first_name' => 'Ana', 'last_name' => 'Paz', 'fields' => ['other' => 'kept']]);

        return [ContactList::create(['name' => 'News']), Tag::create(['name' => 'VIP'])];
    });

    $import = startImport($this->team, uploadCsv($this->team, "email,first,last,city\nana@example.com,Anita,,Salta\n"), [
        'mapping' => ['email', 'first_name', 'last_name', 'field:city'], 'update_existing' => $update, 'list' => $list->id, 'tag' => $tag->id,
    ]);

    expect([$import->created_count, $import->existing_count])->toBe([0, 1]);
    within($this->team, function () use ($name, $fields, $list, $tag) {
        $contact = Contact::sole();
        expect($contact->first_name)->toBe($name)->and($contact->last_name)->toBe('Paz')->and($contact->fields)->toEqual($fields)
            ->and($list->contacts()->count())->toBe(1)->and($tag->contacts()->count())->toBe(1);
    });
})->with([
    [true, 'Anita', ['other' => 'kept', 'city' => 'Salta']],
    [false, 'Ana', ['other' => 'kept']],
]);

it('continues after dying at any point, without repeating or losing rows', function () {
    Queue::fake();
    $rows = collect(range(1, 1700))->map(fn ($i) => "p{$i}@example.com,\"Line\n{$i}\"");
    // A repetition far away, in another batch.
    $import = startImport($this->team, uploadCsv($this->team, "email,name\n".$rows->push('p1@example.com,again')->implode("\n")), ['mapping' => ['email', 'first_name']]);

    within($this->team, function () use ($import) {
        $runner = app(ImportRunner::class);

        // One batch per run.
        expect($runner->run($import->id, 0))->toBeFalse()->and(Contact::count())->toBe(500);

        // Dies inside the second batch, after saving the contacts and before saving the position.
        Import::updating(fn () => throw new RuntimeException('killed'));
        expect(fn () => $runner->run($import->id, 0))->toThrow('killed');
        Import::flushEventListeners();
        Import::clearBootedModels();
        expect(Contact::count())->toBe(500)->and($import->fresh()->processed_rows)->toBe(500);

        while (! $runner->run($import->id, 0)) {
        }

        $import = $import->fresh();
        expect($import->status)->toBe(ImportStatus::Completed)
            ->and([$import->processed_rows, $import->created_count, $import->existing_count, $import->failed_count])->toBe([1701, 1700, 0, 1])
            ->and(Contact::count())->toBe(1700)
            ->and(Consent::count())->toBe(1700);

        // A repeated job does nothing.
        expect($runner->run($import->id, 0))->toBeTrue()->and($import->fresh()->processed_rows)->toBe(1701);
    });
});

it('rejects a wrong mapping', function (array $input, string $field) {
    $import = uploadCsv($this->team, "email,name\na@example.com,A\n");

    $this->post(route('contacts.imports.start', [$this->team, $import]), $input + [
        'mapping' => ['email', ''], 'date_order' => 'dmy', 'consent' => true, 'consent_evidence' => 'x',
    ])->assertSessionHasErrors($field);

    within($this->team, fn () => expect($import->fresh()->status)->toBe(ImportStatus::Draft)->and(Contact::count())->toBe(0));
})->with([
    'no email' => [['mapping' => ['', 'first_name']], 'mapping'],
    'repeated destination' => [['mapping' => ['email', 'email']], 'mapping'],
    'unknown field' => [['mapping' => ['email', 'field:nope']], 'mapping'],
    'column that does not exist' => [['mapping' => ['email', '', '', 'first_name']], 'mapping'],
    'no consent' => [['consent' => false], 'consent'],
    'foreign list' => [['list' => 999999], 'list'],
]);

it('rejects files that are not contacts', function (UploadedFile $file) {
    $this->post(route('contacts.imports.store', $this->team), ['file' => $file])->assertSessionHasErrors('file');
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'empty' => [fn () => UploadedFile::fake()->createWithContent('a.csv', '')],
    'only the header' => [fn () => UploadedFile::fake()->createWithContent('a.csv', "email,name\n")],
    'other extension' => [fn () => UploadedFile::fake()->createWithContent('a.php', 'a@example.com')],
    'image renamed' => [fn () => UploadedFile::fake()->createWithContent('a.csv', UploadedFile::fake()->image('a.png')->get())],
    'too large' => [fn () => UploadedFile::fake()->create('a.csv', 20481, 'text/csv')],
]);

it('cannot start twice, and can be cancelled', function () {
    Queue::fake();
    $import = uploadCsv($this->team, "email\na@example.com\n");
    $input = ['mapping' => ['email'], 'date_order' => 'dmy', 'consent' => true, 'consent_evidence' => 'x'];

    $this->post(route('contacts.imports.start', [$this->team, $import]), $input)->assertRedirect();
    $this->post(route('contacts.imports.start', [$this->team, $import]), $input)->assertStatus(409);
    Queue::assertPushedTimes(ProcessImport::class, 1);

    $this->post(route('contacts.imports.cancel', [$this->team, $import]))->assertRedirect();
    within($this->team, fn () => expect(app(ImportRunner::class)->run($import->id, 1))->toBeTrue()->and(Contact::count())->toBe(0));
});

it('marks a failed import and lets it continue', function () {
    Queue::fake();
    $import = startImport($this->team, uploadCsv($this->team, "email\na@example.com\n"), ['mapping' => ['email']]);

    (new ProcessImport($this->team->id, $import->id))->failed();
    within($this->team, fn () => expect($import->fresh()->status)->toBe(ImportStatus::Failed));

    $this->post(route('contacts.imports.resume', [$this->team, $import]))->assertRedirect();
    Queue::assertPushedTimes(ProcessImport::class, 2);
});

it('hides imports from other companies and from viewers', function () {
    $import = uploadCsv($this->team, "email\nsecret@example.com\n");
    $stranger = User::factory()->create();
    $this->actingAs($stranger);

    $this->get(route('contacts.imports.show', [$stranger->currentTeam, $import]))->assertNotFound();
    $this->get(route('contacts.imports.errors', [$stranger->currentTeam, $import]))->assertNotFound();
    foreach (['start', 'resume', 'cancel'] as $action) {
        $this->post(route("contacts.imports.{$action}", [$stranger->currentTeam, $import]))->assertNotFound();
    }

    $this->actingAs(memberOf($this->team, TeamRole::Viewer));
    $this->get(route('contacts.imports.show', [$this->team, $import]))->assertForbidden();
    $this->get(route('contacts.imports.errors', [$this->team, $import]))->assertForbidden();
    foreach (['start', 'resume', 'cancel'] as $action) {
        $this->post(route("contacts.imports.{$action}", [$this->team, $import]))->assertForbidden();
    }
});

it('resumes stuck imports and erases old files and errors', function () {
    Queue::fake();
    $start = fn (Import $import) => startImport($this->team, $import, ['mapping' => ['email']]);
    $stuck = $start(uploadCsv($this->team, "email\na@example.com\n"));
    $draft = uploadCsv($this->team, "email\nb@example.com\n");
    $done = $start(uploadCsv($this->team, "email\nwrong\n"));
    within($this->team, fn () => app(ImportRunner::class)->run($done->id, 1));

    $this->travel(31)->days();
    $this->artisan('malka:maintenance')->assertSuccessful();

    Queue::assertPushedTimes(ProcessImport::class, 3);
    expect(Storage::disk('local')->allFiles())->toBe([$stuck->path])
        ->and(DB::table('import_errors')->count())->toBe(0)
        ->and(DB::table('imports')->where('id', $draft->id)->value('status'))->toBe('cancelled')
        ->and(DB::table('imports')->where('id', $done->id)->value('status'))->toBe('completed');
});

it('erases everything of a deleted company and nothing else', function () {
    $company = Team::factory()->create();
    $company->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);

    foreach ([$this->team, $company] as $team) {
        startImport($team, uploadCsv($team, "email\na@example.com\n"), ['mapping' => ['email']]);
        within($team, fn () => app(Suppressions::class)->add('x@example.com', SuppressionReason::Manual));
    }

    $this->delete(route('teams.destroy', $company), ['name' => $company->name])->assertSessionHasNoErrors();
    $this->artisan('malka:maintenance')->assertSuccessful();

    foreach (['contacts', 'consents', 'imports', 'suppressions'] as $table) {
        expect(DB::table($table)->pluck('team_id')->all())->toBe([$this->team->id]);
    }
    within($this->team, fn () => expect(Suppression::count())->toBe(1));
});
