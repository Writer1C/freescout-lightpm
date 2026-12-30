<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateLightpmTables extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('lightpm_projects')) {
            Schema::create('lightpm_projects', function (Blueprint $table) {
                $table->increments('id');
                $table->string('code', 32)->nullable();
                $table->string('name', 160);
                $table->text('description')->nullable();
                $table->string('color', 16)->default('#2563eb');
                $table->unsignedInteger('owner_user_id')->nullable();
                $table->date('target_date')->nullable();
                $table->enum('status', ['active', 'on_hold', 'completed', 'archived'])->default('active');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent();

                $table->index('status', 'idx_lightpm_proj_status');
                $table->index('owner_user_id', 'idx_lightpm_proj_owner');
            });
        }

        if (!Schema::hasTable('lightpm_tasks')) {
            Schema::create('lightpm_tasks', function (Blueprint $table) {
                $table->unsignedInteger('conversation_id')->primary();
                $table->unsignedInteger('project_id')->nullable();
                $table->unsignedInteger('creator_user_id');
                $table->date('due_date')->nullable();
                $table->date('original_due_date')->nullable();
                $table->unsignedSmallInteger('reschedule_count')->default(0);
                $table->enum('workflow_status', ['in_progress', 'submitted', 'rework', 'accepted'])->default('in_progress');
                $table->dateTime('submitted_at')->nullable();
                $table->unsignedInteger('submitted_by_user_id')->nullable();
                $table->text('completion_report')->nullable();
                $table->dateTime('accepted_at')->nullable();
                $table->unsignedInteger('accepted_by_user_id')->nullable();
                $table->tinyInteger('completed_on_time')->nullable()->comment('1 = accepted on/before due_date, 0 = late');
                $table->dateTime('escalated_at')->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent();

                $table->index('project_id', 'idx_lightpm_task_project');
                $table->index('creator_user_id', 'idx_lightpm_task_creator');
                $table->index(['workflow_status', 'due_date'], 'idx_lightpm_task_due_status');
                $table->foreign('project_id', 'fk_lightpm_tasks_project')
                    ->references('id')
                    ->on('lightpm_projects')
                    ->onDelete('set null');
            });
        }

        if (!Schema::hasTable('lightpm_subtasks')) {
            Schema::create('lightpm_subtasks', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('conversation_id');
                $table->string('title', 255);
                $table->unsignedInteger('assignee_user_id')->nullable();
                $table->date('due_date')->nullable();
                $table->tinyInteger('is_done')->default(0);
                $table->dateTime('done_at')->nullable();
                $table->unsignedInteger('done_by_user_id')->nullable();
                $table->text('report_text')->nullable();
                $table->unsignedInteger('linked_conversation_id')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->dateTime('created_at')->useCurrent();

                $table->index('conversation_id', 'idx_lightpm_sub_conv');
                $table->index(['assignee_user_id', 'is_done'], 'idx_lightpm_sub_assignee');
                $table->index('linked_conversation_id', 'idx_lightpm_sub_linked');
            });
        }

        if (!Schema::hasTable('lightpm_events')) {
            Schema::create('lightpm_events', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('conversation_id');
                $table->unsignedInteger('actor_user_id');
                $table->enum('event_type', [
                    'created',
                    'deadline_set',
                    'deadline_changed',
                    'subtask_added',
                    'subtask_done',
                    'subtask_reopened',
                    'subtask_promoted',
                    'submitted',
                    'rework',
                    'accepted',
                    'project_changed',
                    'escalated',
                ]);
                $table->string('old_value', 255)->nullable();
                $table->string('new_value', 255)->nullable();
                $table->text('comment')->nullable();
                $table->dateTime('notified_at')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->index(['conversation_id', 'created_at'], 'idx_lightpm_ev_conv');
                $table->index(['event_type', 'created_at'], 'idx_lightpm_ev_type');
                $table->index(['notified_at', 'id'], 'idx_lightpm_ev_notif');
            });
        }
    }

    public function down()
    {
        DB::statement('DROP VIEW IF EXISTS v_lightpm_projects_summary');
        DB::statement('DROP VIEW IF EXISTS v_lightpm_discipline_by_user');
        DB::statement('DROP VIEW IF EXISTS v_lightpm_tasks_overview');

        Schema::dropIfExists('lightpm_events');
        Schema::dropIfExists('lightpm_subtasks');
        Schema::dropIfExists('lightpm_tasks');
        Schema::dropIfExists('lightpm_projects');
    }
}
