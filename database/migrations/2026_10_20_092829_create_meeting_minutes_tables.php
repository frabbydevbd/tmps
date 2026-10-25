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
        // Where the meeting's record stands. The summary is the meeting's notes.
        Schema::create('meeting_minutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->unique()->constrained('meetings')->cascadeOnDelete();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('current_version')->default(0);
            $table->unsignedInteger('approved_version')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        // Each submitted record, frozen. Approved versions are never changed.
        Schema::create('meeting_minute_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_minutes_id')->constrained('meeting_minutes')->cascadeOnDelete();
            $table->unsignedInteger('version');
            // in_review, approved or returned.
            $table->string('status', 20);
            $table->json('content');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('note')->nullable();

            $table->unique(['meeting_minutes_id', 'version']);
        });

        Schema::create('meeting_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('agenda_item_id')->nullable()->constrained('meeting_agenda_items')->nullOnDelete();
            $table->text('statement');
            $table->text('rationale')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('decided_on');
            // agreed, in_progress, implemented or reversed.
            $table->string('status', 20)->default('agreed');
            // The task that carries it out, if any.
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['meeting_id', 'status']);
        });

        Schema::create('meeting_risks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('agenda_item_id')->nullable()->constrained('meeting_agenda_items')->nullOnDelete();
            // risk, issue, blocker or question.
            $table->string('kind', 20);
            $table->string('title', 500);
            $table->text('description')->nullable();
            $table->string('severity', 10)->default('medium');
            $table->foreignId('owner_id')->nullable()->constrained('employees')->nullOnDelete();
            // open, mitigating or resolved.
            $table->string('status', 20)->default('open');
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['meeting_id', 'status']);
        });

        Schema::table('meeting_agenda_items', function (Blueprint $table) {
            // What was said about the item, for the minutes.
            $table->text('discussion')->nullable()->after('duration_minutes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('meeting_agenda_items', function (Blueprint $table) {
            $table->dropColumn('discussion');
        });
        Schema::dropIfExists('meeting_risks');
        Schema::dropIfExists('meeting_decisions');
        Schema::dropIfExists('meeting_minute_versions');
        Schema::dropIfExists('meeting_minutes');
    }
};
