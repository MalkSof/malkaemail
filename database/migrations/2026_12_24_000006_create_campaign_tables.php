<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            // active, pending (waiting for approval) or suspended.
            $table->string('sending_status', 20)->default('active');
            $table->string('sending_status_reason')->nullable();
            // Null: the default of the server.
            $table->unsignedInteger('daily_limit')->nullable();
        });

        Schema::table('provider_connections', function (Blueprint $table) {
            // Identifies the connection in the address that receives events.
            $table->string('webhook_token', 40)->nullable()->unique();
            $table->string('topic_arn')->nullable();
            $table->string('configuration_set', 64)->nullable();
            $table->timestamp('events_confirmed_at')->nullable();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name', 100);
            $table->string('status', 20)->default('draft');
            $table->string('problem', 30)->nullable();
            $table->string('subject', 200)->default('');
            $table->string('preheader', 200)->nullable();
            $table->string('from_name', 100)->default('');
            $table->string('from_email', 254)->default('');
            $table->string('reply_to', 254)->nullable();
            $table->string('locale', 5);
            $table->text('mjml');
            // Frozen when the campaign starts.
            $table->text('html')->nullable();
            $table->text('text')->nullable();
            $table->string('audience_type', 10)->nullable();
            $table->unsignedBigInteger('audience_id')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'id']);
            $table->index('status');
        });

        Schema::create('campaign_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id');
            $table->unsignedBigInteger('campaign_id');
            $table->text('url');

            $table->index(['campaign_id']);
            $table->foreign(['team_id', 'campaign_id'])->references(['team_id', 'id'])->on('campaigns')->cascadeOnDelete();
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id');
            $table->unsignedBigInteger('campaign_id');
            // Without foreign key: the record of what was sent survives the contact.
            $table->unsignedBigInteger('contact_id');
            $table->char('email_hash', 64);
            $table->string('status', 10)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('provider_message_id')->nullable();
            $table->string('error', 100)->nullable();
            $table->string('bounce_type', 10)->nullable();
            foreach (['queued', 'sending', 'sent', 'delivered', 'bounced', 'complained', 'opened', 'clicked', 'unsubscribed'] as $moment) {
                $table->timestamp("{$moment}_at")->nullable();
            }

            // The guarantee against sending a campaign twice to the same person.
            $table->unique(['campaign_id', 'contact_id']);
            $table->index(['campaign_id', 'status', 'id']);
            $table->index('contact_id');
            $table->foreign(['team_id', 'campaign_id'])->references(['team_id', 'id'])->on('campaigns')->cascadeOnDelete();
        });

        DB::statement("CREATE INDEX campaign_recipients_in_flight ON campaign_recipients (status, queued_at) WHERE status IN ('queued', 'sending')");
        DB::statement("CREATE INDEX campaign_recipients_next ON campaign_recipients (team_id, attempts, campaign_id, id) WHERE status = 'pending'");
        DB::statement('CREATE INDEX campaign_recipients_team_sent ON campaign_recipients (team_id, sent_at) WHERE sent_at IS NOT NULL');

        Schema::create('daily_usage', function (Blueprint $table) {
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->unsignedInteger('sent')->default(0);

            $table->primary(['team_id', 'date']);
        });

        // Old months are erased by dropping their partition. The key must include
        // the partition column, and the provider repeats the same date.
        DB::statement(<<<'SQL'
            CREATE TABLE email_events (
                team_id bigint NOT NULL,
                campaign_id bigint NOT NULL,
                recipient_id bigint NOT NULL,
                link_id bigint,
                type varchar(20) NOT NULL,
                data jsonb NOT NULL DEFAULT '{}',
                dedupe_key char(64) NOT NULL,
                occurred_at timestamp(0) NOT NULL,
                PRIMARY KEY (occurred_at, dedupe_key)
            ) PARTITION BY RANGE (occurred_at)
        SQL);
        DB::statement('CREATE INDEX email_events_recipient ON email_events (recipient_id, type)');
        DB::statement('CREATE INDEX email_events_campaign ON email_events (campaign_id, type)');
        DB::statement('CREATE TABLE email_events_default PARTITION OF email_events DEFAULT');
    }

    public function down(): void
    {
        foreach (['email_events', 'daily_usage', 'campaign_recipients', 'campaign_links', 'campaigns'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('provider_connections', fn (Blueprint $table) => $table->dropColumn(['webhook_token', 'topic_arn', 'configuration_set', 'events_confirmed_at']));
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn(['sending_status', 'sending_status_reason', 'daily_limit']));
    }
};
