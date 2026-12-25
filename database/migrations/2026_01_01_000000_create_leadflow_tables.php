<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $org = fn (Blueprint $t) => $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
        $user = fn (Blueprint $t, string $name) => $t->foreignId($name)->nullable()->constrained('users')->nullOnDelete();
        $ref = fn (Blueprint $t, string $name, string $table) => $t->foreignId($name)->nullable()->constrained($table)->nullOnDelete();

        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('timezone', 60)->default('UTC');
            $t->string('currency', 3)->default('INR');
            $t->timestamps();
        });
        Schema::table('users', fn (Blueprint $t) => $t->unsignedBigInteger('current_organization_id')->nullable());

        Schema::create('roles', function (Blueprint $t) {
            $t->string('key', 20)->primary();
            $t->string('name');
            $t->unsignedTinyInteger('level');
        });
        DB::table('roles')->insert([
            ['key' => 'viewer', 'name' => 'Read only', 'level' => 0], ['key' => 'sales', 'name' => 'Sales executive', 'level' => 1],
            ['key' => 'manager', 'name' => 'Manager', 'level' => 2], ['key' => 'admin', 'name' => 'Admin', 'level' => 3],
        ]);

        Schema::create('organization_members', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 20);
            $t->foreign('role')->references('key')->on('roles');
            $t->timestamps();
            $t->unique(['organization_id', 'user_id']);
        });
        Schema::create('invitations', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->string('email');
            $t->string('role', 20);
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->unique(['organization_id', 'email']);
        });
        Schema::create('api_tokens', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('token_hash', 64)->unique();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) use ($org, $user) {
            $t->id();
            $org($t);
            $t->string('name');
            $t->string('website')->nullable();
            $t->string('industry', 100)->nullable();
            $t->string('size', 40)->nullable();
            $t->string('location')->nullable();
            $t->text('notes')->nullable();
            $user($t, 'owner_id');
            $t->json('custom')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'name']);
        });
        Schema::create('contacts', function (Blueprint $t) use ($org, $user, $ref) {
            $t->id();
            $org($t);
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('job_title', 100)->nullable();
            $ref($t, 'company_id', 'companies');
            $t->string('address', 500)->nullable();
            $t->text('notes')->nullable();
            $user($t, 'owner_id');
            $t->json('custom')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'email']);
        });
        Schema::create('leads', function (Blueprint $t) use ($org, $user, $ref) {
            $t->id();
            $org($t);
            $t->string('name');
            $t->string('company_name')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('whatsapp', 40)->nullable();
            $t->string('website')->nullable();
            $t->string('location')->nullable();
            $t->string('industry', 100)->nullable();
            $t->string('source', 30)->default('manual');
            $t->string('status', 30)->default('new');
            $user($t, 'owner_id');
            $t->string('priority', 10)->default('medium');
            $t->decimal('estimated_value', 15, 2)->nullable();
            $t->text('notes')->nullable();
            $t->json('custom')->nullable();
            $t->unsignedInteger('score')->default(0);
            $t->json('score_detail')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->timestamp('converted_at')->nullable();
            $t->unsignedBigInteger('merged_into_id')->nullable();
            $ref($t, 'contact_id', 'contacts');
            $t->timestamps();
            $t->index(['organization_id', 'status']);
            $t->index(['organization_id', 'email']);
        });
        Schema::create('pipelines', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::create('pipeline_stages', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->unsignedInteger('position');
            $t->unsignedTinyInteger('probability')->default(0);
            $t->string('type', 10)->default('open');
            $t->timestamps();
            $t->index(['pipeline_id', 'position']);
        });
        Schema::create('deals', function (Blueprint $t) use ($org, $user, $ref) {
            $t->id();
            $org($t);
            $t->string('title');
            $t->decimal('value', 15, 2)->default(0);
            $t->date('expected_close')->nullable();
            $user($t, 'owner_id');
            $ref($t, 'lead_id', 'leads');
            $ref($t, 'contact_id', 'contacts');
            $ref($t, 'company_id', 'companies');
            $t->foreignId('pipeline_id')->constrained();
            $t->foreignId('stage_id')->constrained('pipeline_stages');
            $t->unsignedTinyInteger('probability')->default(0);
            $t->string('status', 10)->default('open');
            $t->string('lost_reason', 500)->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('notes')->nullable();
            $t->json('custom')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'status']);
        });
        Schema::create('deal_stage_history', function (Blueprint $t) use ($org, $user, $ref) {
            $t->id();
            $org($t);
            $t->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $t->string('from_stage', 60)->nullable();
            $t->string('to_stage', 60);
            $user($t, 'user_id');
            $t->timestamp('created_at');
        });
        // Tasks and follow-ups share a table; "type" tells them apart.
        Schema::create('tasks', function (Blueprint $t) use ($org, $user) {
            $t->id();
            $org($t);
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('type', 12)->default('task');
            $t->timestamp('due_at')->nullable();
            $t->timestamp('remind_at')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->string('priority', 10)->default('medium');
            $t->string('status', 12)->default('open');
            $user($t, 'owner_id');
            $t->string('recurrence', 10)->default('none');
            $t->timestamp('completed_at')->nullable();
            $t->string('subject_type', 10)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'status', 'due_at']);
            $t->index(['subject_type', 'subject_id']);
        });
        foreach (['notes' => false, 'activities' => true] as $name => $isActivity) {
            Schema::create($name, function (Blueprint $t) use ($org, $user, $isActivity) {
                $t->id();
                $org($t);
                $t->string('subject_type', 10);
                $t->unsignedBigInteger('subject_id');
                $user($t, 'user_id');
                if ($isActivity) {
                    $t->string('type', 30);
                }
                $t->text('body');
                $t->timestamps();
                $t->index(['organization_id', 'subject_type', 'subject_id']);
            });
        }
        Schema::create('tags', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->string('name', 40);
            $t->timestamps();
            $t->unique(['organization_id', 'name']);
        });
        Schema::create('taggables', function (Blueprint $t) {
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->string('subject_type', 10);
            $t->unsignedBigInteger('subject_id');
            $t->primary(['tag_id', 'subject_type', 'subject_id']);
            $t->index(['subject_type', 'subject_id']);
        });
        Schema::create('custom_fields', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->string('entity', 10);
            $t->string('key', 40);
            $t->string('label', 60);
            $t->string('type', 12);
            $t->json('options')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'entity', 'key']);
        });
        Schema::create('scoring_rules', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->string('label', 80);
            $t->string('field', 30);
            $t->string('operator', 20);
            $t->string('value')->nullable();
            $t->integer('points');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('saved_filters', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('entity', 10);
            $t->string('name', 60);
            $t->json('query');
            $t->boolean('shared')->default(false);
            $t->timestamps();
        });
        Schema::create('notifications', function (Blueprint $t) use ($org) {
            $t->id();
            $org($t);
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('link')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'read_at']);
        });
        Schema::create('import_jobs', function (Blueprint $t) use ($org, $user) {
            $t->id();
            $org($t);
            $user($t, 'user_id');
            $t->string('entity', 10);
            $t->string('filename');
            $t->string('status', 10)->default('preview');
            $t->longText('content')->nullable();
            $t->unsignedInteger('total')->default(0);
            $t->unsignedInteger('created')->default(0);
            $t->unsignedInteger('updated')->default(0);
            $t->unsignedInteger('skipped')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->json('problems')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) use ($org, $user) {
            $t->id();
            $org($t);
            $user($t, 'user_id');
            $t->string('action', 60);
            $t->string('detail', 500)->default('');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'import_jobs', 'notifications', 'saved_filters', 'scoring_rules', 'custom_fields', 'taggables', 'tags',
            'activities', 'notes', 'tasks', 'deal_stage_history', 'deals', 'pipeline_stages', 'pipelines', 'leads', 'contacts',
            'companies', 'api_tokens', 'invitations', 'organization_members', 'roles', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('current_organization_id'));
    }
};
