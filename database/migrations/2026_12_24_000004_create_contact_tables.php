<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Foreign keys between company tables include team_id: the database itself
 * rejects, for example, a contact of one company in a list of another.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            // Always normalized by App\Contacts\EmailAddress.
            $table->string('email', 254);
            $table->char('email_hash', 64);
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->jsonb('fields')->default('{}');
            $table->timestamps();

            $table->unique(['team_id', 'email']);
            $table->unique(['team_id', 'id']);
        });

        foreach (['contact_lists', 'tags', 'segments'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('team_id')->constrained()->restrictOnDelete();
                $table->string('name', 100);

                if ($name === 'segments') {
                    $table->jsonb('rules');
                }

                $table->timestamps();

                $table->unique(['team_id', 'id']);
            });

            DB::statement("CREATE UNIQUE INDEX {$name}_team_id_name_unique ON {$name} (team_id, lower(name))");
        }

        foreach (['contact_list_members' => ['contact_list_id', 'contact_lists'], 'contact_tag' => ['tag_id', 'tags']] as $pivot => [$column, $parent]) {
            Schema::create($pivot, function (Blueprint $table) use ($column, $parent) {
                $table->unsignedBigInteger('team_id');
                $table->unsignedBigInteger($column);
                $table->unsignedBigInteger('contact_id');
                $table->timestamp('created_at')->useCurrent();

                $table->primary([$column, 'contact_id']);
                $table->index(['team_id', 'contact_id']);
                $table->foreign(['team_id', $column])->references(['team_id', 'id'])->on($parent)->cascadeOnDelete();
                $table->foreign(['team_id', 'contact_id'])->references(['team_id', 'id'])->on('contacts')->cascadeOnDelete();
            });
        }

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            // Key inside contacts.fields. Never changes.
            $table->string('key', 50);
            $table->string('name', 100);
            $table->string('type', 20);
            $table->timestamps();

            $table->unique(['team_id', 'key']);
        });

        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            // No foreign key: the record must survive the user.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status', 20);
            $table->string('original_name');
            $table->string('path')->nullable();
            $table->string('delimiter', 1);
            $table->boolean('has_header');
            $table->jsonb('columns');
            $table->jsonb('sample');
            $table->jsonb('mapping')->default('{}');
            $table->unsignedBigInteger('contact_list_id')->nullable();
            $table->unsignedBigInteger('tag_id')->nullable();
            $table->string('date_order', 3)->default('dmy');
            $table->boolean('update_existing')->default(false);
            $table->text('consent_evidence')->nullable();
            // Where the next batch starts. Saved together with its contacts.
            $table->unsignedBigInteger('byte_offset');
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('existing_count')->default(0);
            $table->unsignedInteger('suppressed_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'id']);
        });

        Schema::create('import_errors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id');
            $table->unsignedBigInteger('import_id');
            $table->unsignedInteger('row_number');
            $table->string('email')->nullable();
            $table->string('reason', 30);
            $table->string('detail', 100)->nullable();

            $table->index(['import_id', 'id']);
            $table->foreign(['team_id', 'import_id'])->references(['team_id', 'id'])->on('imports')->cascadeOnDelete();
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id');
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('import_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type', 20);
            $table->string('source', 20);
            $table->text('evidence')->nullable();
            $table->timestamp('created_at');

            $table->index(['team_id', 'contact_id']);
            $table->index(['import_id', 'contact_id']);
            $table->foreign(['team_id', 'contact_id'])->references(['team_id', 'id'])->on('contacts')->cascadeOnDelete();
            $table->foreign(['team_id', 'import_id'])->references(['team_id', 'id'])->on('imports')->restrictOnDelete();
        });

        // Not linked to contacts: it must survive the deletion of the contact.
        Schema::create('suppressions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->char('email_hash', 64);
            // Cleared when the contact is deleted. The hash keeps blocking.
            $table->string('email', 254)->nullable();
            $table->string('reason', 20);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'email_hash']);
        });
    }

    public function down(): void
    {
        foreach (['suppressions', 'consents', 'import_errors', 'imports', 'custom_fields', 'contact_tag', 'contact_list_members', 'segments', 'tags', 'contact_lists', 'contacts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
