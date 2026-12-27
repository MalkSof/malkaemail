<?php

namespace App\Console\Commands;

use App\Actions\Teams\CreateTeam;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class InstallCommand extends Command
{
    protected $signature = 'malka:install';

    protected $description = 'Prepare the database and create the first administrator';

    public function handle(CreateTeam $createTeam): int
    {
        if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        if (User::query()->where('is_admin', true)->exists()) {
            $this->components->info(__('Malka Mail is already installed.'));

            return self::SUCCESS;
        }

        $company = text(__('Company name'), required: true, validate: $this->rule(['string', 'max:255']));
        $name = text(__('Your name'), required: true, validate: $this->rule(['string', 'max:255']));
        $email = text(__('Email address'), required: true, validate: $this->rule(['email', 'max:255', 'unique:users,email']));
        $password = password(__('Password'), required: true, validate: $this->rule([Password::min(12)]));

        DB::transaction(function () use ($createTeam, $company, $name, $email, $password): void {
            $user = new User(['name' => $name, 'email' => strtolower($email), 'password' => $password]);

            // Not mass assignable on purpose.
            $user->is_admin = true;
            $user->save();
            $user->markEmailAsVerified();

            $createTeam->handle($user, $company, isPersonal: true);
        });

        $this->components->info(__('Done. Log in at :url', ['url' => route('login')]));

        return self::SUCCESS;
    }

    /**
     * @param  array<int, mixed>  $rules
     */
    private function rule(array $rules): \Closure
    {
        return fn (string $value): ?string => Validator::make(['value' => $value], ['value' => $rules])
            ->errors()
            ->first('value') ?: null;
    }
}
