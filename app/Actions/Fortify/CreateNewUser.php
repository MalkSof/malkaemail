<?php

namespace App\Actions\Fortify;

use App\Actions\Teams\CreateTeam;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\RegistrationMode;
use App\Models\AccessRequest;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private CreateTeam $createTeam)
    {
        //
    }

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $this->ensureRegistrationIsAllowed($input);

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $this->createTeam->handle($user, __(":name's Team", ['name' => $user->name]), isPersonal: true);
            // It did its job, and we do not keep data that we do not need.
            AccessRequest::where('email', strtolower($user->email))->delete();

            return $user;
        });
    }

    /**
     * @param  array<string, string>  $input
     */
    private function ensureRegistrationIsAllowed(array $input): void
    {
        $allowed = match (RegistrationMode::current()) {
            RegistrationMode::Open => true,
            RegistrationMode::Closed => false,
            RegistrationMode::Invite => TeamInvitation::query()
                ->pending()
                ->where('code', $input['invitation'] ?? '')
                ->whereRaw('LOWER(email) = ?', [strtolower($input['email'] ?? '')])
                ->exists()
                || AccessRequest::invited($input['access'] ?? null)?->email === strtolower($input['email'] ?? ''),
        };

        if (! $allowed) {
            throw ValidationException::withMessages([
                'email' => __('You need an invitation sent to this email address to create an account.'),
            ]);
        }
    }
}
