<?php

namespace App\Contacts;

use App\Enums\CustomFieldType;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\CustomField;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Validates the rules of a segment and turns them into a query.
 *
 * Fields and operators come from fixed lists and values are always bound:
 * no text from the user becomes SQL.
 */
class SegmentRules
{
    private const OPERATORS = [
        'text' => ['equals', 'not_equals', 'contains', 'not_contains', 'starts_with', 'empty', 'not_empty'],
        'number' => ['equals', 'not_equals', 'greater', 'less', 'empty', 'not_empty'],
        'date' => ['equals', 'before', 'after', 'last_days', 'older_days', 'empty', 'not_empty'],
        'boolean' => ['yes', 'no', 'empty', 'not_empty'],
        'list' => ['in', 'not_in'],
        'tag' => ['in', 'not_in'],
    ];

    private const WITHOUT_VALUE = ['empty', 'not_empty', 'yes', 'no'];

    /** @var array<string, array{label: string, type: string}>|null */
    private ?array $fields = null;

    /** @return array<string, array{label: string, type: string}> */
    public function fields(): array
    {
        return $this->fields ??= [
            'email' => ['label' => __('Email'), 'type' => 'text'],
            'first_name' => ['label' => __('First name'), 'type' => 'text'],
            'last_name' => ['label' => __('Last name'), 'type' => 'text'],
            'created_at' => ['label' => __('Date added'), 'type' => 'date'],
            'list' => ['label' => __('List'), 'type' => 'list'],
            'tag' => ['label' => __('Tag'), 'type' => 'tag'],
            ...CustomField::orderBy('name')->get()->mapWithKeys(fn (CustomField $field) => [
                "field:{$field->key}" => ['label' => $field->name, 'type' => $field->type->value],
            ])->all(),
        ];
    }

    /** @return array<string, list<string>> */
    public static function operators(): array
    {
        return self::OPERATORS;
    }

    /** @return list<string> */
    public static function operatorsWithoutValue(): array
    {
        return self::WITHOUT_VALUE;
    }

    /**
     * Returns the value ready to store, or false when the condition is not valid.
     */
    public function cleanValue(string $field, string $operator, ?string $value): string|false|null
    {
        $type = $this->fields()[$field]['type'] ?? null;

        if ($type === null || ! in_array($operator, self::OPERATORS[$type], true)) {
            return false;
        }

        if (in_array($operator, self::WITHOUT_VALUE, true)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return false;
        }

        if ($operator === 'last_days' || $operator === 'older_days') {
            return preg_match('/\A[1-9]\d{0,3}\z/', $value) === 1 ? $value : false;
        }

        if ($type === 'list' || $type === 'tag') {
            $exists = preg_match('/\A\d{1,18}\z/', $value) === 1
                && ($type === 'list' ? ContactList::whereKey($value)->exists() : Tag::whereKey($value)->exists());

            return $exists ? $value : false;
        }

        $parsed = mb_strlen($value) > 200 ? null : CustomFieldType::from($type)->parse($value);

        return $parsed === null ? false : (string) $parsed;
    }

    /**
     * @param  Builder<Contact>  $query
     * @param  array{match: string, conditions: list<array{field: string, operator: string, value: string|null}>}  $rules
     */
    public function apply(Builder $query, array $rules): void
    {
        // Without conditions a segment would mean "everyone".
        if ($rules['conditions'] === []) {
            throw new InvalidArgumentException('A segment needs at least one condition.');
        }

        $query->where(function (Builder $group) use ($rules): void {
            foreach ($rules['conditions'] as $condition) {
                $group->where(
                    fn (Builder $one) => $this->condition($one, $condition['field'], $condition['operator'], (string) $condition['value']),
                    boolean: $rules['match'] === 'any' ? 'or' : 'and',
                );
            }
        });
    }

    /** @param Builder<Contact> $query */
    private function condition(Builder $query, string $field, string $operator, string $value): void
    {
        $type = $this->fields()[$field]['type'] ?? throw new InvalidArgumentException("Unknown segment field [{$field}].");

        if ($type === 'list' || $type === 'tag') {
            $relation = $type === 'list' ? 'lists' : 'tags';
            $table = $type === 'list' ? 'contact_lists' : 'tags';
            $filter = fn (Builder $related) => $related->where("{$table}.id", (int) $value);

            $operator === 'in' ? $query->whereHas($relation, $filter) : $query->whereDoesntHave($relation, $filter);

            return;
        }

        [$sql, $bindings] = $this->expression($field, $type);
        $escaped = addcslashes($value, '\\%_');
        $number = $type === 'number' ? '?::numeric' : '?';

        [$where, $extra] = match ($operator) {
            'empty' => ["{$sql} IS NULL", []],
            'not_empty' => ["{$sql} IS NOT NULL", []],
            'yes' => ["{$sql} = 'true'", []],
            'no' => ["{$sql} = 'false'", []],
            'equals' => $type === 'text' ? ["lower({$sql}) = lower(?)", [$value]] : ["{$sql} = {$number}", [$value]],
            // An empty value is different from any other.
            'not_equals' => $type === 'text' ? ["lower({$sql}) IS DISTINCT FROM lower(?)", [$value]] : ["{$sql} IS DISTINCT FROM {$number}", [$value]],
            'contains' => ["{$sql} ILIKE ?", ["%{$escaped}%"]],
            'not_contains' => ["({$sql} ILIKE ?) IS NOT TRUE", ["%{$escaped}%"]],
            'starts_with' => ["{$sql} ILIKE ?", ["{$escaped}%"]],
            'greater', 'after' => ["{$sql} > {$number}", [$value]],
            'less', 'before' => ["{$sql} < {$number}", [$value]],
            'last_days' => ["{$sql} BETWEEN ? AND ?", [now()->subDays((int) $value)->toDateString(), now()->toDateString()]],
            'older_days' => ["{$sql} < ?", [now()->subDays((int) $value)->toDateString()]],
            default => throw new InvalidArgumentException("Unknown segment operator [{$operator}]."),
        };

        $query->whereRaw($where, [...$bindings, ...$extra]);
    }

    /**
     * Dates are compared as ISO text (YYYY-MM-DD), which keeps their order.
     *
     * @return array{literal-string, list<string>}
     */
    private function expression(string $field, string $type): array
    {
        if (str_starts_with($field, 'field:')) {
            $key = substr($field, 6);

            return $type === 'number'
                ? ["(CASE WHEN jsonb_typeof(contacts.fields->(?::text)) = 'number' THEN (contacts.fields->>(?::text))::numeric END)", [$key, $key]]
                : ['(contacts.fields->>(?::text))', [$key]];
        }

        return match ($field) {
            'email' => ['contacts.email', []],
            'first_name' => ['contacts.first_name', []],
            'last_name' => ['contacts.last_name', []],
            'created_at' => ["to_char(contacts.created_at, 'YYYY-MM-DD')", []],
            default => throw new InvalidArgumentException("Unknown segment field [{$field}]."),
        };
    }
}
