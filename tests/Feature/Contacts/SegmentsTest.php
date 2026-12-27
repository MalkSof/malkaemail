<?php

use App\Contacts\SegmentRules;
use App\Contacts\Suppressions;
use App\Enums\SuppressionReason;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\CustomField;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->team = $this->owner->currentTeam;

    [$this->list, $this->tag] = within($this->team, function () {
        foreach (['age' => 'number', 'birthday' => 'date', 'member' => 'boolean', 'city' => 'text'] as $key => $type) {
            CustomField::create(['key' => $key, 'name' => ucfirst($key), 'type' => $type]);
        }

        $list = ContactList::create(['name' => 'News']);
        $tag = Tag::create(['name' => 'VIP']);

        $ana = Contact::factory()->create(['email' => 'ana@example.com', 'first_name' => 'Ana', 'fields' => ['age' => 9, 'birthday' => '1990-05-01', 'member' => true, 'city' => 'Rosario']]);
        Contact::factory()->create(['email' => 'bea@example.com', 'first_name' => 'Bea', 'fields' => ['age' => 10.5, 'birthday' => '2001-01-01', 'member' => false, 'city' => '100% Salta']]);
        $caro = Contact::factory()->create(['email' => 'caro@example.com', 'first_name' => null, 'fields' => []]);
        $caro->forceFill(['created_at' => now()->subDays(40)])->save();

        $ana->lists()->attach($list);
        $ana->tags()->attach($tag);

        return [$list, $tag];
    });
});

it('finds the right contacts', function (string $field, string $operator, ?string $value, array $expected) {
    $value = $value === 'list' ? (string) $this->list->id : ($value === 'tag' ? (string) $this->tag->id : $value);

    $names = within($this->team, function () use ($field, $operator, $value) {
        $rules = app(SegmentRules::class);
        $clean = $rules->cleanValue($field, $operator, $value);
        expect($clean)->not->toBeFalse();

        $query = Contact::query();
        $rules->apply($query, ['match' => 'all', 'conditions' => [['field' => $field, 'operator' => $operator, 'value' => $clean]]]);

        return $query->orderBy('email')->pluck('email')->map(fn ($email) => strtok($email, '@'))->all();
    });

    expect($names)->toBe($expected);
})->with([
    ['email', 'contains', 'EA@', ['bea']],
    ['email', 'equals', 'ANA@example.com', ['ana']],
    ['email', 'not_contains', 'ana', ['bea', 'caro']],
    ['first_name', 'starts_with', 'b', ['bea']],
    'empty differs from any value' => ['first_name', 'not_equals', 'Ana', ['bea', 'caro']],
    ['first_name', 'empty', null, ['caro']],
    ['field:city', 'equals', 'rosario', ['ana']],
    ['field:city', 'not_equals', 'rosario', ['bea', 'caro']],
    'percent is literal' => ['field:city', 'contains', '0%', ['bea']],
    'compares as numbers' => ['field:age', 'greater', '9', ['bea']],
    ['field:age', 'less', '10', ['ana']],
    ['field:age', 'equals', '10,5', ['bea']],
    ['field:age', 'not_equals', '9', ['bea', 'caro']],
    ['field:birthday', 'before', '2000-01-01', ['ana']],
    ['field:birthday', 'after', '01/01/2000', ['bea']],
    ['field:member', 'yes', null, ['ana']],
    ['field:member', 'no', null, ['bea']],
    ['field:member', 'empty', null, ['caro']],
    ['created_at', 'last_days', '30', ['ana', 'bea']],
    ['created_at', 'older_days', '30', ['caro']],
    ['list', 'in', 'list', ['ana']],
    ['list', 'not_in', 'list', ['bea', 'caro']],
    ['tag', 'in', 'tag', ['ana']],
    ['tag', 'not_in', 'tag', ['bea', 'caro']],
]);

it('combines conditions without leaving the company', function () {
    within(User::factory()->create()->currentTeam, fn () => Contact::factory()->create(['email' => 'ana@other.example']));
    $conditions = [['field' => 'email', 'operator' => 'contains', 'value' => 'ana'], ['field' => 'email', 'operator' => 'contains', 'value' => 'bea']];

    $count = fn (string $match) => $this->postJson(route('contacts.segments.preview', $this->team), ['match' => $match, 'conditions' => $conditions]);

    $this->actingAs($this->owner);
    $count('any')->assertOk()->assertExactJson(['total' => 2, 'mailable' => 2]);
    $count('all')->assertExactJson(['total' => 0, 'mailable' => 0]);

    within($this->team, fn () => app(Suppressions::class)->add('ana@example.com', SuppressionReason::Bounce));
    $count('any')->assertExactJson(['total' => 2, 'mailable' => 1]);
});

it('saves a segment and uses it as a filter', function () {
    $this->actingAs($this->owner)->post(route('contacts.segments.store', $this->team), [
        'name' => 'Adults', 'match' => 'all', 'conditions' => [['field' => 'field:age', 'operator' => 'greater', 'value' => '10']],
    ])->assertSessionHasNoErrors();

    $segment = within($this->team, fn () => Segment::sole());
    $this->get(route('contacts.index', [$this->team, 'segment' => $segment->id]))->assertInertia(fn ($page) => $page->where('total', 1));
    $this->get(route('contacts.segments.edit', [$this->team, $segment]))->assertOk();
});

it('rejects invalid rules', function (array $condition) {
    $this->actingAs($this->owner)
        ->postJson(route('contacts.segments.preview', $this->team), ['match' => 'all', 'conditions' => [$condition]])
        ->assertStatus(422);
})->with([
    'unknown field' => [['field' => 'team_id', 'operator' => 'equals', 'value' => '1']],
    'SQL as a field' => [['field' => "field:x' OR 1=1 --", 'operator' => 'equals', 'value' => '1']],
    'operator of another type' => [['field' => 'email', 'operator' => 'greater', 'value' => '1']],
    'missing value' => [['field' => 'email', 'operator' => 'equals', 'value' => '']],
    'text as a number' => [['field' => 'field:age', 'operator' => 'greater', 'value' => 'x']],
    'foreign list' => [['field' => 'list', 'operator' => 'in', 'value' => '999999']],
]);

it('requires at least one condition', function () {
    $this->actingAs($this->owner)
        ->postJson(route('contacts.segments.preview', $this->team), ['match' => 'all', 'conditions' => []])
        ->assertStatus(422);
});

it('does not delete what a segment uses', function () {
    within($this->team, fn () => Segment::create(['name' => 'S', 'rules' => ['match' => 'all', 'conditions' => [
        ['field' => 'list', 'operator' => 'in', 'value' => (string) $this->list->id],
        ['field' => 'field:city', 'operator' => 'not_empty', 'value' => null],
    ]]]));
    $city = within($this->team, fn () => CustomField::where('key', 'city')->sole());

    $this->actingAs($this->owner);
    $this->delete(route('contacts.groups.destroy', [$this->team, 'lists', $this->list->id]));
    $this->delete(route('contacts.fields.destroy', [$this->team, $city]));
    $this->delete(route('contacts.groups.destroy', [$this->team, 'tags', $this->tag->id]));

    within($this->team, fn () => expect(ContactList::count())->toBe(1)
        ->and(CustomField::where('key', 'city')->exists())->toBeTrue()
        ->and(Tag::count())->toBe(0)
        ->and(Contact::count())->toBe(3));
});
