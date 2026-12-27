<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            // Shown in the footer of every campaign. Required to send.
            $table->string('postal_address')->nullable();
        });

        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->text('mjml');
            $table->timestamps();

            $table->unique(['team_id', 'id']);
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            // Random and public: emails link to it.
            $table->string('file', 50)->unique();
            $table->string('original_name');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('bytes');
            $table->timestamps();

            $table->unique(['team_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
        Schema::dropIfExists('templates');
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn('postal_address'));
    }
};
