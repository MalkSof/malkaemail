<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            // When an administrator approves a company again, its old bounces do not count.
            $table->timestamp('reputation_since')->nullable();
            $table->string('ses_tenant_arn')->nullable();
        });

        Schema::create('abuse_reports', function (Blueprint $table) {
            $table->id();
            // Null when the person did not come from an email of ours.
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->string('email', 254)->nullable();
            $table->text('message');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['resolved_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abuse_reports');
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn(['reputation_since', 'ses_tenant_arn']));
    }
};
