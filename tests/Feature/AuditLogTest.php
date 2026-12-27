<?php

use App\Enums\TeamRole;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\User;
use App\Tenancy\TeamContext;
use Illuminate\Support\Facades\DB;

it('records logins and failed attempts without storing the password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-secret']);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $logs = DB::table('audit_logs')->where('user_id', $user->id)->orderBy('id')->get();

    expect($logs->pluck('action')->all())->toBe(['auth.login_failed', 'auth.logged_in'])
        ->and($logs->toJson())->not->toContain('wrong-secret');
});

it('records role changes', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $team->members()->attach($member, ['role' => TeamRole::Viewer->value]);

    $this->actingAs($owner)->patch(route('teams.members.update', [$team, $member]), ['role' => 'editor']);

    $this->assertDatabaseHas('audit_logs', [
        'team_id' => $team->id,
        'user_id' => $owner->id,
        'action' => 'member.role_changed',
    ]);
});

it('cannot be edited or deleted', function (string $operation) {
    $team = Team::factory()->create();

    app(TeamContext::class)->run($team, function () use ($operation) {
        $log = AuditLog::forceCreate(['action' => 'team.updated', 'properties' => []]);

        $operation === 'update' ? $log->forceFill(['action' => 'team.created'])->save() : $log->delete();
    });
})->with(['update', 'delete'])->throws(LogicException::class);
