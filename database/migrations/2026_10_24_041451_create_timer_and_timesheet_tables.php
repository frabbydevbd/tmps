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
        // A running or paused timer. One per person, so two cannot run at once.
        Schema::create('time_timers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('description', 500)->nullable();
            $table->boolean('is_billable')->default(false);
            // Start of the running stretch; null while paused.
            $table->timestamp('running_since')->nullable();
            $table->unsignedInteger('elapsed_seconds')->default(0);
            $table->timestamp('started_at');
            $table->timestamps();
        });

        // A person's week of time, sent for approval.
        Schema::create('timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('week_start');
            // draft, submitted, approved or rejected.
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('total_minutes')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'week_start']);
            $table->index(['status', 'week_start']);
        });

        // Every submission, decision and reopening, never changed afterwards.
        Schema::create('timesheet_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timesheet_id')->constrained('timesheets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 30);
            $table->unsignedInteger('total_minutes')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Time on or before locked_until cannot change. The newest row per company wins.
        Schema::create('time_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->date('locked_until')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('time_locks');
        Schema::dropIfExists('timesheet_activities');
        Schema::dropIfExists('timesheets');
        Schema::dropIfExists('time_timers');
    }
};
