<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // A recurring rule plus the details every generated occurrence starts from.
        Schema::create('meeting_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('frequency', 10);
            $table->unsignedSmallInteger('interval')->default(1);
            $table->json('weekdays')->nullable();
            $table->date('start_date');
            $table->string('end_type', 10)->default('never');
            $table->date('end_date')->nullable();
            $table->unsignedSmallInteger('max_occurrences')->nullable();
            $table->string('start_time', 5);
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('timezone', 64);
            $table->json('template');
            $table->date('generated_until')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->nullable()->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('series_id')->nullable()->constrained('meeting_series')->nullOnDelete();
            $table->date('occurrence_date')->nullable();
            $table->boolean('is_exception')->default(false);
            $table->string('title');
            $table->string('type', 20)->default('meeting');
            $table->text('purpose')->nullable();
            $table->text('objectives')->nullable();
            $table->text('pre_reading')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('organizer_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('chair_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('timezone', 64);
            $table->string('location')->nullable();
            $table->string('online_url', 500)->nullable();
            $table->string('visibility', 20)->default('participants');
            $table->string('status', 20)->default('scheduled');
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // One generated occurrence per series and local date.
            $table->unique(['series_id', 'occurrence_date']);
            $table->index(['company_id', 'starts_at']);
            $table->index(['starts_at', 'ends_at']);
            $table->index('organizer_id');
            $table->index('project_id');
        });

        Schema::create('meeting_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->boolean('is_required')->default(true);
            $table->string('rsvp', 20)->default('invited');
            $table->string('rsvp_note', 500)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->string('attendance', 20)->nullable();
            $table->timestamps();

            $table->unique(['meeting_id', 'employee_id']);
            $table->index('employee_id');
        });

        Schema::create('meeting_agenda_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->timestamps();

            $table->index(['meeting_id', 'position']);
        });

        Schema::create('meeting_action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->string('title', 500);
            $table->foreignId('assignee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index('meeting_id');
            $table->unique('task_id');
        });

        Schema::create('meeting_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40);
            $table->json('changes')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['meeting_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('meeting_activities');
        Schema::dropIfExists('meeting_action_items');
        Schema::dropIfExists('meeting_agenda_items');
        Schema::dropIfExists('meeting_participants');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('meeting_series');
    }
};
