<?php

namespace App\Http\Requests\Contacts;

use App\Contacts\SegmentRules;
use App\Models\Segment;
use Illuminate\Validation\Validator;

class SaveSegmentRequest extends ContactsRequest
{
    /** @var list<array{field: string, operator: string, value: string|null}> */
    private array $conditions = [];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $segment = $this->route('segment');

        return [
            // The preview does not save, so it has no name.
            ...($this->routeIs('contacts.segments.preview') ? [] : [
                'name' => $segment instanceof Segment
                    ? $this->nameRules('segments', $segment->id)
                    : [...$this->nameRules('segments'), $this->limit('segments', 100)],
            ]),
            'match' => ['required', 'in:all,any'],
            'conditions' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'conditions.*.field' => ['required', 'string', 'max:60'],
            'conditions.*.operator' => ['required', 'string', 'max:20'],
            'conditions.*.value' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $rules = app(SegmentRules::class);

            foreach ($this->array('conditions') as $index => $condition) {
                $value = $rules->cleanValue($condition['field'], $condition['operator'], $condition['value'] ?? null);

                if ($value === false) {
                    $validator->errors()->add("conditions.{$index}.value", __('Complete this condition with a valid value.'));
                } else {
                    $this->conditions[] = ['field' => $condition['field'], 'operator' => $condition['operator'], 'value' => $value];
                }
            }
        }];
    }

    /** @return array{match: string, conditions: list<array{field: string, operator: string, value: string|null}>} */
    public function segmentRules(): array
    {
        return ['match' => $this->validated('match'), 'conditions' => $this->conditions];
    }
}
