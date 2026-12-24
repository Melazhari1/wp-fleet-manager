<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('url');
            $table->string('ssh_host');
            $table->unsignedInteger('ssh_port')->default(22);
            $table->string('ssh_user');
            $table->text('ssh_private_key'); // encrypted by the model
            $table->text('ssh_public_key');
            $table->text('ssh_host_key')->nullable(); // saved at the first connection
            $table->string('wp_path');
            $table->string('wp_binary')->default('wp');
            $table->json('check_paths');
            $table->string('expected_text')->nullable();
            $table->boolean('restore_database')->default(false);
            $table->string('wp_version')->nullable();
            $table->string('wp_new_version')->nullable();
            $table->string('php_version')->nullable();
            $table->string('sync_status')->default('never');
            $table->text('sync_error')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('slug');
            $table->string('name');
            $table->string('version')->nullable();
            $table->string('new_version')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'type', 'slug']);
        });

        Schema::create('updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10);
            $table->string('slug');
            $table->string('name');
            $table->string('from_version')->nullable();
            $table->string('to_version')->nullable();
            $table->string('status', 20)->default('queued');
            $table->json('steps');
            $table->text('error')->nullable();
            $table->string('target_path', 1000)->nullable();
            $table->string('backup_path', 1000)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['site_id', 'type', 'slug', 'status']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('site_name')->nullable(); // still readable after the site is removed
            $table->string('message', 1000);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['activities', 'updates', 'components', 'sites'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
