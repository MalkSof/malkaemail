<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

/** Only from the terminal: nobody can become an administrator from the web. */
class AdminCommand extends Command
{
    protected $signature = 'malka:admin {email} {--remove}';

    protected $description = 'Give or take away the administration of the server';

    public function handle(AuditLogger $audit): int
    {
        $user = User::where('email', strtolower($this->argument('email')))->first();

        if ($user === null) {
            $this->components->error(__('There is no user with that email.'));

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => ! $this->option('remove')])->save();
        $audit->record(AuditAction::AdministratorChanged, user: $user, properties: ['summary' => $user->is_admin ? 'added' : 'removed']);
        $this->components->info(__('Done.'));

        return self::SUCCESS;
    }
}
