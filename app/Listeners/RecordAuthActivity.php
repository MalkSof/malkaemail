<?php

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

class RecordAuthActivity
{
    private const ACTIONS = [
        Registered::class => AuditAction::Registered,
        Login::class => AuditAction::LoggedIn,
        Failed::class => AuditAction::LoginFailed,
        Logout::class => AuditAction::LoggedOut,
        PasswordReset::class => AuditAction::PasswordChanged,
        TwoFactorAuthenticationConfirmed::class => AuditAction::TwoFactorEnabled,
        TwoFactorAuthenticationDisabled::class => AuditAction::TwoFactorDisabled,
    ];

    public function __construct(private AuditLogger $audit) {}

    public function subscribe(Dispatcher $events): void
    {
        foreach (self::ACTIONS as $event => $action) {
            $events->listen($event, function (object $event) use ($action): void {
                $this->record($action, $event->user ?? null);
            });
        }
    }

    private function record(AuditAction $action, ?Authenticatable $user): void
    {
        $this->audit->record($action, user: $user instanceof User ? $user : null);
    }
}
