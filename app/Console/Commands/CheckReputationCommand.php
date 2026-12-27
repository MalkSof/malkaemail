<?php

namespace App\Console\Commands;

use App\Admin\CompanyControl;
use App\Campaigns\Reputation;
use App\Models\Team;
use Illuminate\Console\Command;

class CheckReputationCommand extends Command
{
    protected $signature = 'malka:check-reputation';

    protected $description = 'Suspend the companies with too many bounces or complaints';

    public function handle(Reputation $reputation, CompanyControl $control): int
    {
        foreach (Team::whereKey($reputation->toSuspend())->get() as $team) {
            $problem = $reputation->problem($reputation->of(collect([$team]))[$team->id]);

            if ($problem !== null) {
                $control->suspend($team, $problem);
                $this->components->warn("{$team->name}: {$problem->value}");
            }
        }

        return self::SUCCESS;
    }
}
