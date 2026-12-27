<?php

use App\Enums\TeamRole;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\User;
use App\Tenancy\BelongsToTeam;
use App\Tenancy\CrossTeamWrite;
use App\Tenancy\MissingTeamContext;
use App\Tenancy\TeamContext;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Tables with team_id that are read before a team is active, and why. */
const TABLES_WITHOUT_SCOPE = [
    'team_members' => 'Decides which teams a user can enter.',
    'team_invitations' => 'Read by people who are not members yet.',
    'contact_list_members' => 'Pivot: read through scoped models, and its foreign keys include team_id.',
    'daily_usage' => 'A counter: App\\Campaigns\\DailyLimit always receives the company.',
    'abuse_reports' => 'Written by the public and read only by administrators of the server.',
    'contact_tag' => 'Pivot: read through scoped models, and its foreign keys include team_id.',
];

function auditLogFor(Team $team, string $summary = 'x'): AuditLog
{
    return app(TeamContext::class)->run($team, fn () => AuditLog::forceCreate([
        'action' => 'team.updated',
        'properties' => ['summary' => $summary],
    ]));
}

/** @return list<RoutingRoute> */
function teamRoutes(): array
{
    return array_values(array_filter(
        Route::getRoutes()->getRoutes(),
        fn (RoutingRoute $route) => array_intersect(['team', 'current_team'], $route->parameterNames()) !== [],
    ));
}

function urlFor(RoutingRoute $route, Team $team): string
{
    return '/'.preg_replace_callback(
        '/\{(\w+)[^}]*\}/',
        fn (array $match) => match ($match[1]) {
            'team', 'current_team' => $team->slug,
            'kind' => 'lists',
            default => '1',
        },
        $route->uri(),
    );
}

it('requires the team scope on every table with a team_id column', function () {
    $scoped = collect(File::allFiles(app_path('Models')))
        ->map(fn ($file) => 'App\\Models\\'.str_replace(['/', '\\', '.php'], ['\\', '\\', ''], $file->getRelativePathname()))
        ->filter(fn (string $class) => in_array(BelongsToTeam::class, class_uses_recursive($class), true))
        ->map(fn (string $class) => (new $class)->getTable());

    $tables = collect(Schema::getTables(schema: 'public'))
        ->pluck('name')
        // Partitions are only read through their parent table.
        ->reject(fn (string $table) => str_starts_with($table, 'email_events_'))
        ->filter(fn (string $table) => Schema::hasColumn($table, 'team_id'));

    expect($tables)->toContain('audit_logs')
        ->and($tables->diff($scoped)->diff(array_keys(TABLES_WITHOUT_SCOPE))->values()->all())->toBe([]);
});

it('rejects outsiders on every team route', function () {
    $team = Team::factory()->create();
    $outsider = User::factory()->create();

    expect(teamRoutes())->not->toBeEmpty();

    foreach (teamRoutes() as $route) {
        $method = $route->methods()[0];
        $status = $this->actingAs($outsider)->call($method, urlFor($route, $team))->getStatusCode();

        expect($status)->toBeIn([403, 404], "{$method} {$route->uri()} answered {$status}");
    }

    expect($outsider->fresh()->current_team_id)->not->toBe($team->id);
});

it('sends guests to the login page on every team route', function () {
    $team = Team::factory()->create();

    foreach (teamRoutes() as $route) {
        $this->call($route->methods()[0], urlFor($route, $team))->assertRedirect(route('login'));
    }
});

it('only returns rows of the active team', function () {
    [$mine, $other] = Team::factory()->count(2)->create();
    $log = auditLogFor($mine);
    $foreign = auditLogFor($other);

    app(TeamContext::class)->run($mine, function () use ($log, $foreign) {
        expect(AuditLog::pluck('id')->all())->toBe([$log->id])
            ->and(AuditLog::find($foreign->id))->toBeNull();
    });
});

it('fails instead of returning everything when there is no active team', function () {
    AuditLog::count();
})->throws(MissingTeamContext::class);

it('does not write rows into another team', function () {
    [$mine, $other] = Team::factory()->count(2)->create();

    app(TeamContext::class)->run($mine, fn () => AuditLog::forceCreate([
        'team_id' => $other->id,
        'action' => 'team.updated',
        'properties' => [],
    ]));
})->throws(CrossTeamWrite::class);

it('does not delete rows of another team', function () {
    [$mine, $other] = Team::factory()->count(2)->create();
    $foreign = auditLogFor($other);

    app(TeamContext::class)->run($mine, fn () => $foreign->delete());
})->throws(CrossTeamWrite::class);

it('restores the previous team after a nested run, even on errors', function () {
    [$a, $b] = Team::factory()->count(2)->create();
    $context = app(TeamContext::class);

    $context->run($a, function () use ($context, $a, $b) {
        try {
            $context->run($b, fn () => throw new Exception);
        } catch (Exception) {
        }

        expect($context->id())->toBe($a->id);
    });
});

it('shows each company only its own activity', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    auditLogFor($owner->currentTeam, 'mine');
    auditLogFor($other->currentTeam, 'foreign');

    $this->actingAs($owner)
        ->get(route('teams.activity', $owner->currentTeam))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('teams/Activity')->has('logs', 1)->where('logs.0.details', 'mine'));
});

it('hides the activity log from editors and viewers', function (TeamRole $role) {
    $team = Team::factory()->create();
    $user = User::factory()->create();
    $team->members()->attach($user, ['role' => $role->value]);

    $this->actingAs($user)->get(route('teams.activity', $team))->assertForbidden();
})->with([[TeamRole::Editor], [TeamRole::Viewer]]);
