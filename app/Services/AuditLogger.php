<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditLogger
{
    /**
     * Uses the query builder because account events (login, password change)
     * have no team, and AuditLog always requires one.
     *
     * Never pass passwords, tokens or other secrets in $properties.
     *
     * @param  array<string, mixed>  $properties
     */
    public function record(AuditAction $action, ?Team $team = null, ?User $user = null, array $properties = []): void
    {
        DB::table('audit_logs')->insert([
            'team_id' => $team?->id,
            'user_id' => $user === null ? Auth::id() : $user->id,
            'action' => $action->value,
            'properties' => json_encode((object) $properties, JSON_THROW_ON_ERROR),
            'ip_address' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 250),
            'created_at' => now(),
        ]);
    }
}
