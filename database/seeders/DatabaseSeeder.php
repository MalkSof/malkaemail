<?php

namespace Database\Seeders;

use App\Actions\Teams\CreateTeam;
use App\Email\Starters;
use App\Enums\ProviderType;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\ProviderConnection;
use App\Models\SendingDomain;
use App\Models\Tag;
use App\Models\Template;
use App\Models\User;
use App\Tenancy\TeamContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * An invented company to develop and to take screenshots. Every address uses
 * example.com, and its provider does not send anything.
 *
 * User: demo@example.com, password: password.
 */
class DatabaseSeeder extends Seeder
{
    public function run(CreateTeam $createTeam, TeamContext $context): void
    {
        if (app()->isProduction()) {
            throw new LogicException('The example data has a public password. It cannot be used in production.');
        }

        if (User::where('email', 'demo@example.com')->exists()) {
            return;
        }

        $user = User::factory()->create(['name' => 'Julia Demo', 'email' => 'demo@example.com', 'locale' => 'es']);
        $user->forceFill(['is_admin' => true])->save();

        $team = $createTeam->handle($user, 'Café del Sur');
        $team->update(['postal_address' => 'Av. Siempreviva 742, Buenos Aires, Argentina']);

        $context->run($team, function () use ($user): void {
            ProviderConnection::create(['type' => ProviderType::Fake, 'settings' => []]);
            SendingDomain::factory()->verified()->create(['name' => 'cafedelsur.example.com', 'dmarc_found' => true]);

            $contacts = Contact::factory()->count(600)->create();
            $newsletter = ContactList::create(['name' => 'Novedades']);
            $newsletter->contacts()->attach($contacts->modelKeys(), ['team_id' => $newsletter->team_id]);
            $frequent = Tag::create(['name' => 'Cliente frecuente']);
            $frequent->contacts()->attach($contacts->take(140)->modelKeys(), ['team_id' => $frequent->team_id]);

            Template::create(['name' => 'Boletín mensual', 'mjml' => Starters::mjml('newsletter', 'es')]);

            foreach ([['Lanzamiento blend de otoño', 'Llegó el nuevo blend', 9], ['Boletín de abril', 'Tres recetas para el fin de semana', 24]] as [$name, $subject, $days]) {
                $this->sentCampaign($user, $newsletter, $name, $subject, $days);
            }

            $this->campaign($user, $newsletter, 'Ofertas de mayo', '{{first_name|Hola}}, 20% en café en grano');
        });
    }

    private function campaign(User $user, ContactList $list, string $name, string $subject): Campaign
    {
        return Campaign::create([
            'user_id' => $user->id, 'name' => $name, 'subject' => $subject, 'locale' => 'es',
            'from_name' => 'Café del Sur', 'from_email' => 'hola@cafedelsur.example.com',
            'audience_type' => 'list', 'audience_id' => $list->id, 'mjml' => Starters::mjml('promotion', 'es'),
        ]);
    }

    private function sentCampaign(User $user, ContactList $list, string $name, string $subject, int $days): void
    {
        $campaign = $this->campaign($user, $list, $name, $subject);
        $date = now()->subDays($days);
        $campaign->forceFill(['status' => 'completed', 'recipients_count' => 600, 'started_at' => $date, 'finished_at' => $date->addMinutes(3)])->save();

        DB::insert(<<<'SQL'
            INSERT INTO campaign_recipients (team_id, campaign_id, contact_id, email_hash, status, sent_at, delivered_at, opened_at, clicked_at, bounced_at, bounce_type, unsubscribed_at)
            SELECT team_id, ?, id, email_hash, 'sent', d,
                CASE WHEN n > 5 THEN d END,
                CASE WHEN n > 5 AND n * 7 % 100 < 43 THEN d + interval '1 hour' END,
                CASE WHEN n > 5 AND n * 7 % 100 < 9 THEN d + interval '1 hour' END,
                CASE WHEN n <= 5 THEN d END, CASE WHEN n <= 5 THEN 'permanent' END,
                CASE WHEN n IN (100, 200) THEN d + interval '2 hours' END
            FROM (SELECT team_id, id, email_hash, ?::timestamp AS d, row_number() OVER (ORDER BY id) AS n FROM contacts WHERE team_id = ?) c
        SQL, [$campaign->id, $date, $campaign->team_id]);

        foreach (['https://cafedelsur.example.com/blend-otono' => 9, 'https://cafedelsur.example.com/recetas' => 4] as $url => $percent) {
            $link = DB::table('campaign_links')->insertGetId(['team_id' => $campaign->team_id, 'campaign_id' => $campaign->id, 'url' => $url]);
            DB::insert(<<<'SQL'
                INSERT INTO email_events (team_id, campaign_id, recipient_id, link_id, type, dedupe_key, occurred_at)
                SELECT team_id, campaign_id, id, ?, 'clicked', encode(sha256((id || ':' || ?::text)::bytea), 'hex'), clicked_at
                FROM campaign_recipients WHERE campaign_id = ? AND clicked_at IS NOT NULL AND id % 9 < ?
            SQL, [$link, $url, $campaign->id, $percent]);
        }
    }
}
