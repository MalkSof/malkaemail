<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Mail\Domains\DomainService;
use App\Models\SendingDomain;
use App\Models\Team;
use App\Services\AuditLogger;
use App\Tenancy\TeamContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckDomainsCommand extends Command
{
    protected $signature = 'malka:check-domains';

    protected $description = 'Check pending domains every hour and verified ones every day';

    public function handle(TeamContext $context, DomainService $domains, AuditLogger $audit): int
    {
        // Pending domains are forgotten after two weeks; the button still works.
        $due = DB::table('sending_domains')
            ->where(fn ($query) => $query->whereNull('verified_at')->where('updated_at', '>', now()->subDays(14)))
            ->orWhere(fn ($query) => $query->whereNotNull('verified_at')->where('checked_at', '<', now()->subDay()))
            ->orderBy('id')
            ->pluck('team_id', 'id');

        foreach ($due as $id => $teamId) {
            $context->run($teamId, function () use ($id, $teamId, $domains, $audit) {
                $domain = SendingDomain::whereKey($id)->first();

                if ($domain === null) {
                    return;
                }

                $wasVerified = $domain->verified_at !== null;
                // One company's bad credentials must not stop the others.
                rescue(fn () => $domains->check($domain));

                if ($wasVerified !== ($domain->verified_at !== null)) {
                    $audit->record(
                        $wasVerified ? AuditAction::DomainLost : AuditAction::DomainVerified,
                        Team::whereKey($teamId)->first(),
                        properties: ['summary' => $domain->name],
                    );
                }
            });

            // SES accepts one management request per second.
            sleep(app()->runningUnitTests() ? 0 : 1);
        }

        return self::SUCCESS;
    }
}
