<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // Null for account events that do not belong to a team.
            $table->foreignId('team_id')->nullable()->constrained()->restrictOnDelete();
            // No foreign key: the record must survive the user.
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('action', 50);
            $table->jsonb('properties');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');

            $table->index(['team_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
