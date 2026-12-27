<?php

use App\Contacts\EmailAddress;
use App\Contacts\Suppressions;
use App\Enums\CustomFieldType;
use App\Enums\SuppressionReason;
use App\Enums\TeamRole;
use App\Models\Consent;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\CustomField;
use App\Models\Segment;
use App\Models\Suppression;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->team = $this->owner->currentTeam;
    $this->other = User::factory()->create()->currentTeam;
});

const NEW_CONTACT = ['email' => 'Ana@Example.com', 'first_name' => 'Ana', 'consent' => true, 'consent_evidence' => 'Signed up in the store'];

it('creates a contact with its consent, lists, tags and fields', function () {
    [$list, $tag] = within($this->team, fn () => [
        ContactList::create(['name' => 'News']),
        Tag::create(['name' => 'VIP']),
        CustomField::create(['key' => 'age', 'name' => 'Age', 'type' => 'number']),
    ]);

    $this->actingAs($this->owner)->post(route('contacts.store', $this->team), [
        ...NEW_CONTACT, 'lists' => [$list->id], 'tags' => [$tag->id], 'fields' => ['age' => '42', 'unknown' => 'x'],
    ])->assertSessionHasNoErrors()->assertRedirect();

    within($this->team, function () {
        $contact = Contact::with(['lists', 'tags', 'consents'])->sole();

        expect($contact->email)->toBe('ana@example.com')
            ->and($contact->fields)->toBe(['age' => 42])
            ->and($contact->lists->pluck('name')->all())->toBe(['News'])
            ->and($contact->tags->pluck('name')->all())->toBe(['VIP'])
            ->and($contact->consents->sole()->evidence)->toBe('Signed up in the store');
    });
});

it('rejects invalid contacts', function (array $input, string $field) {
    within($this->team, function () {
        Contact::factory()->create(['email' => 'taken@example.com']);
        CustomField::create(['key' => 'age', 'name' => 'Age', 'type' => 'number']);
        app(Suppressions::class)->add('gone@example.com', SuppressionReason::Unsubscribed);
    });

    $this->actingAs($this->owner)->post(route('contacts.store', $this->team), $input + NEW_CONTACT)->assertSessionHasErrors($field);
    within($this->team, fn () => expect(Contact::count())->toBe(1));
})->with([
    'invalid email' => [['email' => 'nope'], 'email'],
    'repeated' => [['email' => 'TAKEN@example.com'], 'email'],
    'unsubscribed' => [['email' => 'gone@example.com'], 'email'],
    'without consent' => [['consent' => false], 'consent'],
    'without evidence' => [['consent_evidence' => ''], 'consent_evidence'],
    'invalid number' => [['fields' => ['age' => 'old']], 'fields.age'],
]);

it('does not accept lists or tags of another company', function () {
    [$list, $tag] = within($this->other, fn () => [ContactList::create(['name' => 'X']), Tag::create(['name' => 'X'])]);

    $this->actingAs($this->owner)
        ->post(route('contacts.store', $this->team), [...NEW_CONTACT, 'lists' => [$list->id], 'tags' => [$tag->id]])
        ->assertSessionHasErrors(['lists.0', 'tags.0']);
});

it('refuses in the database to mix companies', function () {
    $contact = within($this->team, fn () => Contact::factory()->create());
    $list = within($this->other, fn () => ContactList::create(['name' => 'X']));

    DB::table('contact_list_members')->insert(['team_id' => $this->team->id, 'contact_list_id' => $list->id, 'contact_id' => $contact->id]);
})->throws(QueryException::class, 'foreign key');

it('never changes the email of a contact', function () {
    $contact = within($this->team, fn () => Contact::factory()->create());

    $this->actingAs($this->owner)->put(route('contacts.update', [$this->team, $contact]), ['email' => 'new@example.com', 'first_name' => 'New'])->assertSessionHasNoErrors();

    within($this->team, fn () => expect(Contact::sole()->only('email', 'first_name'))->toBe(['email' => $contact->email, 'first_name' => 'New']));
});

it('hides every resource of another company', function () {
    $ids = within($this->other, function () {
        $contact = Contact::factory()->create(['email' => 'secret@example.com']);
        app(Suppressions::class)->add('blocked@example.com', SuppressionReason::Manual);

        return [
            'contact' => $contact->id,
            'list' => ContactList::create(['name' => 'Secret list'])->id,
            'tag' => Tag::create(['name' => 'Secret tag'])->id,
            'field' => CustomField::create(['key' => 'secret', 'name' => 'Secret field', 'type' => 'text'])->id,
            'segment' => Segment::create(['name' => 'Secret segment', 'rules' => ['match' => 'all', 'conditions' => [['field' => 'email', 'operator' => 'not_empty', 'value' => null]]]])->id,
            'suppression' => Suppression::sole()->id,
        ];
    });
    $rules = ['match' => 'all', 'conditions' => [['field' => 'email', 'operator' => 'not_empty', 'value' => null]]];

    $this->actingAs($this->owner);
    $team = $this->team;

    $this->get(route('contacts.show', [$team, $ids['contact']]))->assertNotFound();
    $this->put(route('contacts.update', [$team, $ids['contact']]), [])->assertNotFound();
    $this->delete(route('contacts.destroy', [$team, $ids['contact']]))->assertNotFound();
    $this->post(route('contacts.unsubscribe', [$team, $ids['contact']]))->assertNotFound();
    $this->put(route('contacts.groups.update', [$team, 'lists', $ids['list']]), ['name' => 'x'])->assertNotFound();
    $this->delete(route('contacts.groups.destroy', [$team, 'lists', $ids['list']]))->assertNotFound();
    $this->put(route('contacts.groups.update', [$team, 'tags', $ids['tag']]), ['name' => 'x'])->assertNotFound();
    $this->delete(route('contacts.groups.destroy', [$team, 'tags', $ids['tag']]))->assertNotFound();
    $this->put(route('contacts.fields.update', [$team, $ids['field']]), ['name' => 'x'])->assertNotFound();
    $this->delete(route('contacts.fields.destroy', [$team, $ids['field']]))->assertNotFound();
    $this->get(route('contacts.segments.edit', [$team, $ids['segment']]))->assertNotFound();
    $this->put(route('contacts.segments.update', [$team, $ids['segment']]), ['name' => 'x', ...$rules])->assertNotFound();
    $this->delete(route('contacts.segments.destroy', [$team, $ids['segment']]))->assertNotFound();
    $this->delete(route('contacts.suppressions.destroy', [$team, $ids['suppression']]))->assertNotFound();
    $this->get(route('contacts.index', [$team, 'segment' => $ids['segment']]))->assertNotFound();
    $this->post(route('contacts.bulk', $team), ['action' => 'delete', 'contacts' => [$ids['contact']]])->assertRedirect();

    $this->get(route('contacts.index', $team))->assertOk()->assertDontSee('secret', false);
    $this->get(route('contacts.index', [$team, 'list' => $ids['list']]))->assertInertia(fn ($page) => $page->where('total', 0));
    $this->get(route('contacts.groups.index', $team))->assertOk()->assertDontSee('Secret');
    $this->get(route('contacts.segments.index', $team))->assertOk()->assertDontSee('Secret');
    $this->get(route('contacts.suppressions.index', $team))->assertOk()->assertDontSee('blocked@example.com');
    expect($this->get(route('contacts.export', $team))->streamedContent())->not->toContain('secret');

    within($this->other, fn () => expect(Contact::count())->toBe(1)->and(Suppression::count())->toBe(1));
});

it('lets viewers read and nothing else', function () {
    $contact = within($this->team, fn () => Contact::factory()->create());
    $this->actingAs(memberOf($this->team, TeamRole::Viewer));

    foreach (['index', 'groups.index', 'segments.index', 'suppressions.index'] as $page) {
        $this->get(route("contacts.{$page}", $this->team))->assertOk();
    }

    $this->get(route('contacts.show', [$this->team, $contact]))->assertInertia(fn ($page) => $page->where('canManage', false));
    $this->get(route('contacts.create', $this->team))->assertForbidden();
    $this->post(route('contacts.store', $this->team), NEW_CONTACT)->assertForbidden();
    $this->put(route('contacts.update', [$this->team, $contact]), [])->assertForbidden();
    $this->delete(route('contacts.destroy', [$this->team, $contact]))->assertForbidden();
    $this->post(route('contacts.unsubscribe', [$this->team, $contact]))->assertForbidden();
    $this->post(route('contacts.bulk', $this->team), ['action' => 'delete', 'contacts' => [$contact->id]])->assertForbidden();
    $this->get(route('contacts.export', $this->team))->assertForbidden();
    $this->post(route('contacts.groups.store', [$this->team, 'lists']), ['name' => 'x'])->assertForbidden();
    $this->post(route('contacts.fields.store', $this->team), ['name' => 'x', 'type' => 'text'])->assertForbidden();
    $this->get(route('contacts.segments.create', $this->team))->assertForbidden();
    $this->post(route('contacts.segments.store', $this->team), ['name' => 'x'])->assertForbidden();
    $this->post(route('contacts.suppressions.store', $this->team), ['emails' => 'a@example.com'])->assertForbidden();
    $this->get(route('contacts.imports.index', $this->team))->assertForbidden();
    $this->post(route('contacts.imports.store', $this->team))->assertForbidden();
});

it('lets editors manage contacts but not export them', function () {
    $this->actingAs(memberOf($this->team, TeamRole::Editor));

    $this->post(route('contacts.store', $this->team), NEW_CONTACT)->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('contacts.export', $this->team))->assertForbidden();
});

it('filters contacts', function (array $filter, array $expected) {
    within($this->team, function () {
        Contact::factory()->create(['email' => 'ana@example.com', 'first_name' => 'Ana', 'last_name' => 'Paz']);
        Contact::factory()->create(['email' => 'under_score@example.com', 'first_name' => 'Bea', 'last_name' => null]);
        app(Suppressions::class)->add('under_score@example.com', SuppressionReason::Bounce);
    });

    $this->actingAs($this->owner)
        ->get(route('contacts.index', [$this->team, ...$filter]))
        ->assertInertia(fn ($page) => $page->where('total', count($expected))->where('contacts', fn ($rows) => $rows->pluck('email')->all() === $expected));
})->with([
    'full name' => [['q' => 'ana paz'], ['ana@example.com']],
    'wildcards are literal' => [['q' => 'r_s'], ['under_score@example.com']],
    'percent is literal' => [['q' => '%'], []],
    'active' => [['status' => 'active'], ['ana@example.com']],
    'suppressed' => [['status' => 'suppressed'], ['under_score@example.com']],
]);

it('changes many contacts at once', function () {
    [$ids, $list] = within($this->team, fn () => [Contact::factory()->count(3)->create()->modelKeys(), ContactList::create(['name' => 'News'])]);
    $this->actingAs($this->owner);

    $this->post(route('contacts.bulk', $this->team), ['action' => 'add_list', 'target' => $list->id, 'contacts' => $ids]);
    within($this->team, fn () => expect($list->contacts()->count())->toBe(3));

    $this->post(route('contacts.bulk', $this->team), ['action' => 'remove_list', 'target' => $list->id, 'contacts' => [$ids[0]]]);
    within($this->team, fn () => expect($list->contacts()->count())->toBe(2));

    $this->post(route('contacts.bulk', $this->team), ['action' => 'delete', 'contacts' => [$ids[1]]]);
    within($this->team, fn () => expect(Contact::count())->toBe(2));
});

it('keeps unsubscribed people blocked after deleting them', function () {
    $contact = within($this->team, fn () => Contact::factory()->create(['email' => 'ana@example.com']));
    $this->actingAs($this->owner);

    $this->post(route('contacts.unsubscribe', [$this->team, $contact]))->assertRedirect();
    within($this->team, fn () => expect(Consent::latest('id')->first()->type)->toBe('withdrawn'));

    $this->delete(route('contacts.destroy', [$this->team, $contact]))->assertRedirect();

    within($this->team, fn () => expect(Contact::count())->toBe(0)
        ->and(Suppression::sole()->email)->toBeNull()
        ->and(Suppression::sole()->email_hash)->toBe(EmailAddress::hash('ana@example.com')));

    $this->post(route('contacts.store', $this->team), NEW_CONTACT)->assertSessionHasErrors('email');
    $this->get(route('contacts.suppressions.index', [$this->team, 'q' => 'ana@example.com']))->assertInertia(fn ($page) => $page->has('suppressions', 1));
});

it('only lifts what the company decided', function (SuppressionReason $reason, bool $removable) {
    $suppression = within($this->team, function () use ($reason) {
        app(Suppressions::class)->add('ana@example.com', $reason);

        return Suppression::sole();
    });

    $response = $this->actingAs($this->owner)->delete(route('contacts.suppressions.destroy', [$this->team, $suppression]));
    $removable ? $response->assertRedirect() : $response->assertStatus(422);
    within($this->team, fn () => expect(Suppression::count())->toBe($removable ? 0 : 1));
})->with([
    [SuppressionReason::Manual, true],
    [SuppressionReason::Bounce, true],
    [SuppressionReason::Unsubscribed, false],
    [SuppressionReason::Complaint, false],
]);

it('never replaces a decision of the person with a weaker reason', function () {
    within($this->team, function () {
        $service = app(Suppressions::class);
        $service->add('a@example.com', SuppressionReason::Manual);
        $service->add('a@example.com', SuppressionReason::Unsubscribed);
        $service->add('a@example.com', SuppressionReason::Manual);

        expect(Suppression::sole()->reason)->toBe(SuppressionReason::Unsubscribed);
    });
});

it('blocks pasted addresses and rejects the list when one is wrong', function () {
    $this->actingAs($this->owner);

    $this->post(route('contacts.suppressions.store', $this->team), ['emails' => "a@example.com\nwrong"])->assertSessionHasErrors('emails');
    within($this->team, fn () => expect(Suppression::count())->toBe(0));

    $this->post(route('contacts.suppressions.store', $this->team), ['emails' => "A@example.com, b@example.com;\na@example.com"])->assertSessionHasNoErrors();
    within($this->team, fn () => expect(Suppression::orderBy('id')->pluck('email')->all())->toBe(['a@example.com', 'b@example.com']));
});

it('blocks an address in one company only', function () {
    within($this->team, fn () => app(Suppressions::class)->add('ana@example.com', SuppressionReason::Unsubscribed));

    within($this->other, function () {
        Contact::factory()->create(['email' => 'ana@example.com']);
        expect(Contact::query()->mailable()->count())->toBe(1);
    });
});

it('protects names of lists and tags', function () {
    $this->actingAs($this->owner);
    $store = fn (string $kind, string $name) => $this->post(route('contacts.groups.store', [$this->team, $kind]), ['name' => $name]);

    $store('lists', 'News')->assertSessionHasNoErrors();
    $store('lists', 'NEWS')->assertSessionHasErrors('name');
    $store('tags', 'News')->assertSessionHasNoErrors();
});

it('erases the data of a deleted custom field', function () {
    $field = within($this->team, function () {
        Contact::factory()->create(['fields' => ['city' => 'Rosario', 'age' => 3]]);

        return CustomField::create(['key' => 'city', 'name' => 'City', 'type' => 'text']);
    });
    within($this->other, fn () => Contact::factory()->create(['fields' => ['city' => 'Salta']]));

    $this->actingAs($this->owner)->delete(route('contacts.fields.destroy', [$this->team, $field]));

    within($this->team, fn () => expect(Contact::sole()->fields)->toBe(['age' => 3])->and(CustomField::count())->toBe(0));
    within($this->other, fn () => expect(Contact::sole()->fields)->toBe(['city' => 'Salta']));
});

it('exports without formulas and records it', function () {
    within($this->team, function () {
        CustomField::create(['key' => 'balance', 'name' => 'Balance', 'type' => 'number']);
        Contact::factory()->create(['email' => 'a@example.com', 'first_name' => '=HYPERLINK("x")', 'last_name' => null, 'fields' => ['balance' => -5]]);
    });

    $response = $this->actingAs($this->owner)->get(route('contacts.export', $this->team))->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain("\"'=HYPERLINK(\"\"x\"\")\"")->toContain(',-5,')
        ->and(DB::table('audit_logs')->where('action', 'contact.exported')->count())->toBe(1);
});

it('parses custom values', function (CustomFieldType $type, string $input, mixed $expected, string $order = 'dmy') {
    expect($type->parse($input, $order))->toBe($expected);
})->with([
    [CustomFieldType::Number, '12', 12],
    [CustomFieldType::Number, '-1,5', -1.5],
    [CustomFieldType::Number, '0.125', 0.125],
    'ambiguous' => [CustomFieldType::Number, '1.234', null],
    [CustomFieldType::Number, '1.234,56', null],
    [CustomFieldType::Number, '1e5', null],
    [CustomFieldType::Date, '2026-02-28', '2026-02-28'],
    [CustomFieldType::Date, '3/2/2026', '2026-02-03'],
    [CustomFieldType::Date, '3/2/2026', '2026-03-02', 'mdy'],
    [CustomFieldType::Date, '31/12/2026 10:30', '2026-12-31'],
    [CustomFieldType::Date, '30/02/2026', null],
    [CustomFieldType::Boolean, 'Sí', true],
    [CustomFieldType::Boolean, 'no', false],
    [CustomFieldType::Boolean, 'maybe', null],
]);

it('normalizes addresses', function (string $input, ?string $expected) {
    expect(EmailAddress::normalize($input))->toBe($expected);
})->with([
    [' Ana@Example.COM ', 'ana@example.com'],
    ['ana@ñandu.example', 'ana@xn--andu-fqa.example'],
    ['a+tag@example.com', 'a+tag@example.com'],
    ['a@localhost', null],
    ["a@example.com\nBcc: b@example.com", null],
    ['@', null],
    ['', null],
]);
