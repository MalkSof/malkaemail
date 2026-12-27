<?php

namespace App\Http\Requests\Contacts;

use App\Tenancy\TeamContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Base of the requests that change contacts or how they are organized. */
abstract class ContactsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageContacts', $this->route('current_team'));
    }

    /** The id must belong to the active company, not just exist. */
    protected function ownId(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('team_id', app(TeamContext::class)->id());
    }

    /** @return list<string|Closure> */
    protected function nameRules(string $table, ?int $ignoreId = null): array
    {
        return ['required', 'string', 'max:100', function (string $attribute, mixed $value, Closure $fail) use ($table, $ignoreId): void {
            $taken = DB::table($table)
                ->where('team_id', app(TeamContext::class)->id())
                ->whereRaw('lower(name) = lower(?)', [(string) $value])
                ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->exists();

            if ($taken) {
                $fail(__('That name is already in use.'));
            }
        }];
    }

    protected function limit(string $table, int $max): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($table, $max): void {
            if (DB::table($table)->where('team_id', app(TeamContext::class)->id())->count() >= $max) {
                $fail(__('You reached the maximum of :max.', ['max' => $max]));
            }
        };
    }
}
