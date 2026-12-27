<?php

namespace App\Campaigns;

use App\Models\Campaign;
use App\Models\CampaignLink;
use App\Models\CampaignRecipient;
use App\Models\EmailEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The numbers come from the dates of each recipient, so repeated events do not change them. */
class CampaignReport
{
    /** Name => condition over campaign_recipients. */
    private const COUNTS = [
        'pending' => "status IN ('pending', 'queued', 'sending')",
        'sent' => "status = 'sent'",
        'failed' => "status = 'failed'",
        'uncertain' => "status = 'uncertain'",
        'skipped' => "status = 'skipped'",
        'cancelled' => "status = 'cancelled'",
        'delivered' => 'delivered_at IS NOT NULL',
        'opened' => 'opened_at IS NOT NULL',
        'clicked' => 'clicked_at IS NOT NULL',
        'bounced' => 'bounced_at IS NOT NULL',
        'complained' => 'complained_at IS NOT NULL',
        'unsubscribed' => 'unsubscribed_at IS NOT NULL',
    ];

    /**
     * @param  array<int, int>  $campaignIds
     * @return array<int, array<string, int>>
     */
    public function counts(array $campaignIds): array
    {
        $query = CampaignRecipient::query()->toBase()->whereIn('campaign_id', $campaignIds)->groupBy('campaign_id')->select('campaign_id');

        foreach (self::COUNTS as $name => $condition) {
            $query->selectRaw("count(*) FILTER (WHERE {$condition}) AS {$name}");
        }

        $found = $query->get()->keyBy('campaign_id');

        return collect($campaignIds)->mapWithKeys(fn (int $id) => [$id => array_map(
            fn (string $name) => (int) ($found[$id]->{$name} ?? 0),
            array_combine(array_keys(self::COUNTS), array_keys(self::COUNTS)),
        )])->all();
    }

    /** @return list<array{url: string, clicks: int}> People who clicked each link */
    public function links(Campaign $campaign): array
    {
        $clicks = EmailEvent::where('campaign_id', $campaign->id)->where('type', 'clicked')
            ->groupBy('link_id')->toBase()
            ->select('link_id', DB::raw('count(DISTINCT recipient_id) AS total'))->pluck('total', 'link_id');

        $links = $campaign->links()->get()
            ->map(fn (CampaignLink $link) => ['url' => $link->url, 'clicks' => (int) ($clicks[$link->id] ?? 0)])
            ->sortByDesc('clicks');

        return array_values($links->all());
    }

    /** @return Builder<CampaignRecipient>|null Null when there is no such filter */
    public function recipients(Campaign $campaign, string $filter): ?Builder
    {
        $condition = self::COUNTS[$filter] ?? null;

        return $condition === null ? null : CampaignRecipient::with('contact')->where('campaign_id', $campaign->id)->whereRaw($condition);
    }
}
