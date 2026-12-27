<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->text('settings');
            $table->timestamps();
        });

        Schema::create('sending_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->string('name', 253);
            $table->string('ownership_token', 64);
            $table->string('dkim_selector', 63)->nullable();
            $table->jsonb('provider_records');
            $table->boolean('ownership_verified');
            $table->boolean('dkim_verified');
            $table->boolean('dmarc_found');
            $table->boolean('in_conflict');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'name']);
            $table->unique(['team_id', 'id']);
        });

        // Two companies may try to add the same domain, but only one can verify it.
        DB::statement('CREATE UNIQUE INDEX sending_domains_verified_name_unique ON sending_domains (name) WHERE verified_at IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sending_domains');
        Schema::dropIfExists('provider_connections');
    }
};
